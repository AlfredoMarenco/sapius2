<?php

namespace App\Services\Shipping;

use App\Mail\MaterialShipmentDispatchedEmail;
use App\Models\MaterialShipment;
use App\Models\ShippingPackagePreset;
use App\Services\Shipping\Contracts\ShippingProviderInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class ShippingManagerService
{
    public function __construct(
        private SkydropxProvider $skydropx,
        private SoloEnviosProvider $soloEnvios,
        private ShippingOriginService $originService,
    ) {}

    /**
     * @return array<string, array{name: string, mode: string, configured: bool}>
     */
    public function providersStatus(): array
    {
        return [
            'skydropx' => [
                'name' => 'Skydropx',
                'mode' => $this->skydropx->isSandbox() ? 'sandbox' : 'production',
                'configured' => $this->skydropx->isConfigured(),
            ],
            'solo_envios' => [
                'name' => 'Solo Envíos',
                'mode' => $this->soloEnvios->isSandbox() ? 'sandbox' : 'production',
                'configured' => $this->soloEnvios->isConfigured(),
            ],
        ];
    }

    /**
     * @return array{rates: array<int, array<string, mixed>>, errors: array<int, array{provider: string, message: string}>}
     */
    public function quoteShipment(MaterialShipment $shipment): array
    {
        $origin = $this->originService->getOrigin();
        $destination = $this->resolveDestination($shipment);
        $parcel = $this->resolveParcel($shipment);

        $rates = [];
        $errors = [];

        foreach ($this->providers() as $provider) {
            if (! $provider->isConfigured()) {
                continue;
            }

            try {
                $providerRates = $provider->quote($origin, $destination, $parcel);
                foreach ($providerRates as $rate) {
                    $rates[] = $rate;
                }
            } catch (Throwable $e) {
                Log::warning('Error cotizando envío', [
                    'provider' => $provider->getName(),
                    'shipment_id' => $shipment->id,
                    'error' => $e->getMessage(),
                ]);
                $errors[] = [
                    'provider' => $provider->getName(),
                    'message' => $e->getMessage(),
                ];
            }
        }

        usort($rates, fn (array $a, array $b) => ($a['total'] ?? 0) <=> ($b['total'] ?? 0));

        return [
            'rates' => $rates,
            'errors' => $errors,
        ];
    }

    public function emitLabel(
        MaterialShipment $shipment,
        string $providerName,
        string $rateId,
        ?string $quotationId = null,
        ?float $quotedTotal = null,
        ?string $carrierName = null,
        ?string $serviceName = null
    ): MaterialShipment {
        $provider = $this->resolveProvider($providerName);
        if (! $provider->isConfigured()) {
            throw new RuntimeException("El proveedor {$providerName} no está configurado.");
        }

        $origin = $this->originService->getOrigin();
        $destination = $this->resolveDestination($shipment);
        $parcel = $this->resolveParcel($shipment);

        $result = $provider->createShipment($rateId, $origin, $destination, $parcel, [
            'shipment_id' => $shipment->id,
            'quotation_id' => $quotationId,
        ]);

        $externalId = (string) ($result['external_shipment_id'] ?? '');
        $labelUrl = (string) ($result['label_url'] ?? '');
        $trackingNumber = (string) ($result['tracking_number'] ?? '');
        $trackingUrl = (string) ($result['tracking_url'] ?? '');

        $localPath = $this->downloadLabelPdf($shipment->id, $externalId, $labelUrl);

        $shipment->update([
            'delivery_mode' => MaterialShipment::MODE_HOME_SHIPPING,
            'status' => MaterialShipment::STATUS_LABEL_CREATED,
            'provider' => $provider->getName(),
            'carrier' => $carrierName ?: $shipment->carrier,
            'service_level' => $serviceName ?: $shipment->service_level,
            'external_quotation_id' => $quotationId ?: $shipment->external_quotation_id,
            'external_rate_id' => $rateId,
            'external_shipment_id' => $externalId ?: $shipment->external_shipment_id,
            'tracking_number' => $trackingNumber ?: $shipment->tracking_number,
            'tracking_url' => $trackingUrl ?: $shipment->tracking_url,
            'label_url' => $labelUrl ?: $shipment->label_url,
            'label_local_path' => $localPath ?: $shipment->label_local_path,
            'shipping_cost' => $quotedTotal ?? $shipment->shipping_cost,
        ]);

        $shipment->refresh();

        if (! empty($shipment->tracking_number)) {
            $this->sendDispatchedEmail($shipment);
        }

        return $shipment;
    }

    public function syncTracking(MaterialShipment $shipment): MaterialShipment
    {
        if (! $shipment->provider || $shipment->provider === 'manual') {
            return $shipment;
        }

        $provider = $this->resolveProvider($shipment->provider);
        if (! $provider->isConfigured()) {
            return $shipment;
        }

        $hadTracking = ! empty($shipment->tracking_number);

        $data = ! empty($shipment->tracking_number)
            ? $provider->getTracking((string) $shipment->tracking_number, $shipment->external_shipment_id)
            : ($shipment->external_shipment_id
                ? $provider->getShipment((string) $shipment->external_shipment_id)
                : []);

        if (empty($data)) {
            return $shipment;
        }

        $trackingNumber = (string) ($data['tracking_number'] ?? $shipment->tracking_number ?? '');
        $labelUrl = (string) ($data['label_url'] ?? $shipment->label_url ?? '');
        $trackingUrl = (string) ($data['tracking_url'] ?? $shipment->tracking_url ?? '');
        $events = is_array($data['events'] ?? null) ? $data['events'] : $shipment->tracking_events;
        $mappedStatus = $this->mapProviderStatus((string) ($data['status'] ?? ''), $shipment->status);

        $localPath = $shipment->label_local_path;
        if (! $localPath && $labelUrl !== '' && $shipment->external_shipment_id) {
            $localPath = $this->downloadLabelPdf(
                $shipment->id,
                (string) $shipment->external_shipment_id,
                $labelUrl
            );
        }

        $shipment->update([
            'tracking_number' => $trackingNumber ?: $shipment->tracking_number,
            'tracking_url' => $trackingUrl ?: $shipment->tracking_url,
            'label_url' => $labelUrl ?: $shipment->label_url,
            'label_local_path' => $localPath,
            'tracking_events' => $events,
            'status' => $mappedStatus,
            'delivered_at' => $mappedStatus === MaterialShipment::STATUS_DELIVERED
                ? ($shipment->delivered_at ?? now())
                : $shipment->delivered_at,
        ]);

        $shipment->refresh();

        if (! $hadTracking && ! empty($shipment->tracking_number)) {
            $this->sendDispatchedEmail($shipment);
        }

        return $shipment;
    }

    public function sendDispatchedEmail(MaterialShipment $shipment): void
    {
        $shipment->loadMissing('user');
        $email = $shipment->user?->email;
        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new MaterialShipmentDispatchedEmail($shipment));
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar correo de guía generada', [
                'shipment_id' => $shipment->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array<int, ShippingProviderInterface>
     */
    private function providers(): array
    {
        return [
            $this->skydropx,
            $this->soloEnvios,
        ];
    }

    private function resolveProvider(string $name): ShippingProviderInterface
    {
        return match ($name) {
            'skydropx' => $this->skydropx,
            'solo_envios' => $this->soloEnvios,
            default => throw new RuntimeException("Proveedor de envío no soportado: {$name}"),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveDestination(MaterialShipment $shipment): array
    {
        $shipment->loadMissing('user');
        $snapshot = is_array($shipment->address_snapshot) ? $shipment->address_snapshot : [];

        return [
            'name' => $snapshot['recipient_name']
                ?? $snapshot['name']
                ?? $shipment->user?->nombre_completo
                ?? $shipment->user?->name
                ?? 'Alumno',
            'company' => 'Particular',
            'phone' => $snapshot['phone'] ?? $shipment->user?->phone ?? '9990000000',
            'email' => $shipment->user?->email ?? 'envios@sapius.mx',
            'street' => $snapshot['street'] ?? '',
            'ext_number' => $snapshot['ext_number'] ?? '',
            'int_number' => $snapshot['int_number'] ?? '',
            'neighborhood' => $snapshot['neighborhood'] ?? '',
            'postal_code' => $snapshot['postal_code'] ?? '',
            'city' => $snapshot['city'] ?? '',
            'state' => $snapshot['state'] ?? '',
            'country_code' => $snapshot['country_code'] ?? 'MX',
            'reference' => $snapshot['references'] ?? $snapshot['reference'] ?? '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveParcel(MaterialShipment $shipment): array
    {
        $shipment->loadMissing('packagePreset');
        $preset = $shipment->packagePreset ?: ShippingPackagePreset::ensureDefaultExists();

        return [
            'weight_kg' => (float) ($preset->weight_kg ?? 1.0),
            'length_cm' => (float) ($preset->length_cm ?? 30),
            'width_cm' => (float) ($preset->width_cm ?? 22),
            'height_cm' => (float) ($preset->height_cm ?? 5),
            'declared_value' => (float) ($preset->declared_value ?? 500),
            'sat_consignment_note' => (string) ($preset->sat_consignment_note ?? '55101500'),
            'sat_package_type' => (string) ($preset->sat_package_type ?? '4G'),
        ];
    }

    private function downloadLabelPdf(int $shipmentId, string $externalId, string $labelUrl): ?string
    {
        if ($labelUrl === '' || $externalId === '') {
            return null;
        }

        try {
            $response = Http::timeout(20)->get($labelUrl);
            if (! $response->successful() || $response->body() === '') {
                return null;
            }

            $relativePath = "shipping/labels/shipment_{$shipmentId}_{$externalId}.pdf";
            $fullPath = storage_path('app/'.$relativePath);
            File::ensureDirectoryExists(dirname($fullPath));
            File::put($fullPath, $response->body());

            return $relativePath;
        } catch (Throwable $e) {
            Log::warning('No se pudo descargar PDF de guía', [
                'shipment_id' => $shipmentId,
                'label_url' => $labelUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function mapProviderStatus(string $rawStatus, string $fallback): string
    {
        $normalized = strtolower(trim($rawStatus));

        return match (true) {
            str_contains($normalized, 'deliver') || str_contains($normalized, 'entregado') => MaterialShipment::STATUS_DELIVERED,
            str_contains($normalized, 'transit')
                || str_contains($normalized, 'picked')
                || str_contains($normalized, 'in_transit')
                || str_contains($normalized, 'camino') => MaterialShipment::STATUS_IN_TRANSIT,
            str_contains($normalized, 'label') || str_contains($normalized, 'created') => MaterialShipment::STATUS_LABEL_CREATED,
            default => $fallback,
        };
    }
}
