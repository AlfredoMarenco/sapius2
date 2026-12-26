<?php

namespace App\Services\Shipping;

use App\Mail\MaterialShipmentAlertEmail;
use App\Mail\MaterialShipmentDispatchedEmail;
use App\Models\MaterialShipment;
use App\Models\ShippingPackagePreset;
use App\Models\ShippingPickup;
use App\Notifications\ShippingAlertNotification;
use App\Services\Shipping\Contracts\ShippingProviderInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Orquestador de logística de envíos físicos sobre múltiples proveedores (Skydropx, SoloEnvíos).
 * Resuelve cotizaciones, emisión de guías PDF, tracking, lotes, recolecciones y alertas por correo/notificación.
 */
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

    // === Cotización, Emisión y Seguimiento Individual ===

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

        $maxCost = (float) config('shipping.max_recommended_cost', 220.00);
        $maxDays = (int) config('shipping.max_recommended_days', 5);

        foreach ($this->providers() as $provider) {
            if (! $provider->isConfigured()) {
                continue;
            }

            try {
                $providerRates = $provider->quote($origin, $destination, $parcel);
                foreach ($providerRates as $rate) {
                    if (! $this->isCarrierAllowed((string) ($rate['carrier_name'] ?? ''), (string) ($rate['carrier_code'] ?? ''))) {
                        continue;
                    }

                    $total = (float) ($rate['total'] ?? 0);
                    $days = isset($rate['days']) ? (int) $rate['days'] : null;
                    $exceedsCost = $total > $maxCost;
                    $isSlow = $days !== null && $days > $maxDays;

                    $rate['exceeds_cost_cap'] = $exceedsCost;
                    $rate['is_slow_delivery'] = $isSlow;
                    $rate['is_recommended'] = ! $exceedsCost && ! $isSlow;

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

        $lock = Cache::lock("shipping:emit:{$shipment->id}", 30);
        if (! $lock->get()) {
            throw new RuntimeException('Ya se está emitiendo una guía para este envío. Espera unos segundos.');
        }

        try {
            $locked = DB::transaction(function () use ($shipment) {
                $fresh = MaterialShipment::query()->lockForUpdate()->findOrFail($shipment->id);
                if (! empty($fresh->tracking_number) || $fresh->status === MaterialShipment::STATUS_LABEL_CREATED) {
                    throw new RuntimeException('Este envío ya cuenta con una guía generada.');
                }

                if (Schema::hasColumn('material_shipments', 'payment_settled') && $fresh->payment_settled === false) {
                    throw new RuntimeException('El curso del alumno aún tiene saldo pendiente; debe estar 100% liquidado para emitir la guía.');
                }

                if (
                    in_array($fresh->status, [
                        MaterialShipment::STATUS_AWAITING_RESHIP_PAYMENT,
                        MaterialShipment::STATUS_AWAITING_EXCEPTION_PAYMENT,
                    ], true)
                    && $fresh->reship_paid_at === null
                ) {
                    throw new RuntimeException('El alumno aún no ha cubierto el pago de envío/reenvío requerido.');
                }

                return $fresh;
            });

            $shipment = $locked;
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
        } finally {
            $lock->release();
        }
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
            ? (($provider instanceof SoloEnviosProvider || $provider instanceof SkydropxProvider)
                ? $provider->getTracking((string) $shipment->tracking_number, $shipment->external_shipment_id, $shipment->carrier)
                : $provider->getTracking((string) $shipment->tracking_number, $shipment->external_shipment_id))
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
        $events = is_array($data['events'] ?? null) ? $data['events'] : ($shipment->tracking_events ?? []);
        $incidentSummary = $this->detectIncidentOrDeliveryRoute((string) ($data['status'] ?? ''), $events);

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

        if ($mappedStatus === MaterialShipment::STATUS_RETURNED_TO_ORIGIN && $shipment->incident_notified_at === null) {
            $this->sendAlertEmailAndNotification($shipment, 'returned', 'El paquete fue devuelto al remitente en Mérida.');
        } elseif ($incidentSummary !== null && $shipment->incident_notified_at === null) {
            $this->sendAlertEmailAndNotification($shipment, 'delivery_attempt', $incidentSummary);
        }

        return $shipment;
    }

    public function enableReshipCharge(MaterialShipment $shipment, float $baseCost): MaterialShipment
    {
        $markup = (float) config('shipping.reship_markup_percent', 10.0);
        $charge = round($baseCost * (1 + ($markup / 100)), 2);

        $shipment->update([
            'status' => MaterialShipment::STATUS_AWAITING_RESHIP_PAYMENT,
            'shipment_number' => max(2, ((int) ($shipment->shipment_number ?? 1)) + 1),
            'reship_base_cost' => round($baseCost, 2),
            'reship_charge_amount' => $charge,
            'reship_paid_at' => null,
            'reship_payment_reference' => null,
            'tracking_number' => null,
            'tracking_url' => null,
            'label_url' => null,
            'label_local_path' => null,
        ]);

        return $shipment->fresh();
    }

    // === Operaciones en Lote y Recolecciones ===

    /**
     * @param  Collection<int, MaterialShipment>  $shipments
     * @return array<int, array<string, mixed>>
     */
    public function quoteBatch(Collection $shipments): array
    {
        $items = [];
        foreach ($shipments as $shipment) {
            if (Schema::hasColumn('material_shipments', 'payment_settled') && $shipment->payment_settled === false) {
                $items[] = [
                    'shipment_id' => $shipment->id,
                    'student_name' => $shipment->user?->nombre_completo ?: $shipment->user?->name ?: 'Alumno',
                    'eligible' => false,
                    'needs_review' => true,
                    'reason' => 'Saldo pendiente (requiere liquidación 100%)',
                    'rates' => [],
                    'selected_rate' => null,
                ];

                continue;
            }

            try {
                $result = $this->quoteShipment($shipment);
                $rates = $result['rates'] ?? [];
                $recommended = collect($rates)->firstWhere('is_recommended', true);
                $selected = $recommended ?? ($rates[0] ?? null);

                $needsReview = $recommended === null;
                $reason = null;
                if ($selected === null) {
                    $reason = 'Sin tarifas disponibles para FedEx/DHL/Estafeta';
                } elseif ($needsReview) {
                    $reason = ($selected['exceeds_cost_cap'] ?? false)
                        ? 'Supera tope de costo recomendado'
                        : 'Tiempo de entrega mayor a 5 días';
                }

                $items[] = [
                    'shipment_id' => $shipment->id,
                    'student_name' => $shipment->user?->nombre_completo ?: $shipment->user?->name ?: 'Alumno',
                    'eligible' => $selected !== null,
                    'needs_review' => $needsReview,
                    'reason' => $reason,
                    'rates' => $rates,
                    'selected_rate' => $selected,
                ];
            } catch (Throwable $e) {
                $items[] = [
                    'shipment_id' => $shipment->id,
                    'student_name' => $shipment->user?->nombre_completo ?: $shipment->user?->name ?: 'Alumno',
                    'eligible' => false,
                    'needs_review' => true,
                    'reason' => $e->getMessage(),
                    'rates' => [],
                    'selected_rate' => null,
                ];
            }
        }

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $selections
     * @return array{emitted: array<int, int>, failed: array<int, array{shipment_id: int, error: string}>}
     */
    public function emitBatch(array $selections): array
    {
        $emitted = [];
        $failed = [];

        foreach ($selections as $sel) {
            $shipmentId = (int) ($sel['shipment_id'] ?? 0);
            $shipment = MaterialShipment::find($shipmentId);
            if (! $shipment) {
                continue;
            }

            try {
                $this->emitLabel(
                    $shipment,
                    (string) ($sel['provider'] ?? config('shipping.default_provider', 'skydropx')),
                    (string) ($sel['rate_id'] ?? ''),
                    $sel['quotation_id'] ?? null,
                    isset($sel['total']) ? (float) $sel['total'] : null,
                    $sel['carrier_name'] ?? null,
                    $sel['service_name'] ?? null,
                );
                $emitted[] = $shipment->id;
            } catch (Throwable $e) {
                $failed[] = [
                    'shipment_id' => $shipment->id,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'emitted' => $emitted,
            'failed' => $failed,
        ];
    }

    /**
     * @param  Collection<int, MaterialShipment>  $shipments
     * @return array<int, ShippingPickup>
     */
    public function schedulePickupForShipments(
        Collection $shipments,
        string $scheduledDate,
        string $timeStart = '09:00',
        string $timeEnd = '18:00',
        ?int $userId = null
    ): array {
        $origin = $this->originService->getOrigin();
        $grouped = $shipments->groupBy(fn (MaterialShipment $s) => ($s->provider ?: 'skydropx').'|'.($s->carrier ?: 'Paquetería'));
        $pickups = [];

        foreach ($grouped as $key => $group) {
            [$providerName, $carrier] = explode('|', $key, 2);
            $externalIds = $group->pluck('external_shipment_id')->filter()->values()->all();
            $totalWeight = (float) $group->sum(fn (MaterialShipment $s) => (float) ($s->packagePreset?->weight_kg ?? 1.0));

            $status = 'scheduled';
            $externalPickupId = null;
            $providerResponse = [];

            try {
                $provider = $this->resolveProvider($providerName);
                if ($provider->isConfigured() && $externalIds !== []) {
                    $res = $provider->schedulePickup(
                        $origin,
                        $externalIds,
                        $scheduledDate,
                        $timeStart,
                        $timeEnd,
                        $group->count(),
                        $totalWeight
                    );
                    $externalPickupId = $res['external_pickup_id'] ?? null;
                    $status = $res['status'] ?? 'scheduled';
                    $providerResponse = $res['raw'] ?? [];
                } else {
                    $status = 'pending_provider';
                }
            } catch (Throwable $e) {
                $status = 'pending_provider';
                $providerResponse = ['error' => $e->getMessage()];
            }

            $pickup = ShippingPickup::query()->create([
                'provider' => $providerName,
                'carrier' => $carrier,
                'external_pickup_id' => $externalPickupId,
                'scheduled_date' => $scheduledDate,
                'time_window_start' => $timeStart,
                'time_window_end' => $timeEnd,
                'packages_count' => $group->count(),
                'total_weight_kg' => max(0.5, $totalWeight),
                'shipment_ids' => $group->pluck('id')->values()->all(),
                'status' => $status,
                'provider_response' => $providerResponse,
                'created_by_user_id' => $userId,
            ]);

            MaterialShipment::query()
                ->whereIn('id', $group->pluck('id')->all())
                ->update([
                    'pickup_id' => $externalPickupId ?: ('LOCAL-'.$pickup->id),
                    'pickup_scheduled_date' => $scheduledDate,
                ]);

            $pickups[] = $pickup;
        }

        return $pickups;
    }

    // === Notificaciones y Correos de Envío ===

    public function sendAlertEmailAndNotification(MaterialShipment $shipment, string $alertType, string $summary): void
    {
        $shipment->loadMissing('user');
        $user = $shipment->user;
        if (! $user) {
            return;
        }

        try {
            if ($user->email) {
                Mail::to($user->email)->send(new MaterialShipmentAlertEmail($shipment, $alertType, $summary));
            }
            $user->notify(new ShippingAlertNotification([
                'titulo' => $alertType === 'returned' ? 'Paquete devuelto a Mérida' : 'Aviso importante de tu envío',
                'mensaje' => $summary,
                'tipo' => $alertType,
                'shipment_id' => $shipment->id,
                'url' => '/alumno/envios',
            ]));
            $shipment->update(['incident_notified_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar alerta de envío', [
                'shipment_id' => $shipment->id,
                'error' => $e->getMessage(),
            ]);
        }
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

    // === Proveedores, Dirección, Paquete y Mapeo de Estados ===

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
            'solo_envios', 'soloenvios' => $this->soloEnvios,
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
            str_contains($normalized, 'return') || str_contains($normalized, 'devuelto') => MaterialShipment::STATUS_RETURNED_TO_ORIGIN,
            str_contains($normalized, 'deliver') || str_contains($normalized, 'entregado') => MaterialShipment::STATUS_DELIVERED,
            str_contains($normalized, 'transit')
                || str_contains($normalized, 'picked')
                || str_contains($normalized, 'last_mile')
                || str_contains($normalized, 'in_transit')
                || str_contains($normalized, 'camino') => MaterialShipment::STATUS_IN_TRANSIT,
            str_contains($normalized, 'label') || str_contains($normalized, 'created') || str_contains($normalized, 'success') => MaterialShipment::STATUS_LABEL_CREATED,
            default => $fallback,
        };
    }

    private function isCarrierAllowed(string $carrierName, string $carrierCode): bool
    {
        $allowed = config('shipping.allowed_carriers', ['fedex', 'dhl', 'estafeta']);
        if (! is_array($allowed) || $allowed === []) {
            return true;
        }

        $haystack = strtolower(trim($carrierName.' '.$carrierCode));
        foreach ($allowed as $carrier) {
            $needle = strtolower(trim((string) $carrier));
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $events
     */
    private function detectIncidentOrDeliveryRoute(string $rawStatus, array $events): ?string
    {
        $latestDesc = '';
        if (! empty($events)) {
            $last = end($events);
            if (is_array($last)) {
                $latestDesc = (string) ($last['description'] ?? $last['status'] ?? '');
            }
        }

        $combined = strtolower($rawStatus.' '.$latestDesc);
        foreach (['intento', 'attempt', 'ausente', 'exception', 'incidencia'] as $kw) {
            if (str_contains($combined, $kw)) {
                return $latestDesc !== '' ? $latestDesc : 'Tu paquete tuvo una incidencia o intento de entrega fallido.';
            }
        }

        return null;
    }
}
