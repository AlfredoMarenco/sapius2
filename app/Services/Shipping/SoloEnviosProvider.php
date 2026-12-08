<?php

namespace App\Services\Shipping;

use App\Services\Shipping\Contracts\ShippingProviderInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SoloEnviosProvider implements ShippingProviderInterface
{
    public function getName(): string
    {
        return 'solo_envios';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('shipping.soloenvios.api_key', '')) !== '';
    }

    public function isSandbox(): bool
    {
        return (bool) config('shipping.soloenvios.sandbox', true);
    }

    public function getBaseUrl(): string
    {
        $configured = trim((string) config('shipping.soloenvios.base_url', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        return $this->isSandbox()
            ? 'https://sb-api.soloenvios.com/api/v1'
            : 'https://api.soloenvios.com/api/v1';
    }

    public function quote(array $origin, array $destination, array $parcel): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $payload = [
            'address_from' => [
                'postal_code' => (string) ($origin['postal_code'] ?? ''),
                'country_code' => strtoupper((string) ($origin['country_code'] ?? 'MX')),
                'state' => (string) ($origin['state'] ?? ''),
                'city' => (string) ($origin['city'] ?? ''),
                'neighborhood' => (string) ($origin['neighborhood'] ?? ''),
            ],
            'address_to' => [
                'postal_code' => (string) ($destination['postal_code'] ?? ''),
                'country_code' => strtoupper((string) ($destination['country_code'] ?? 'MX')),
                'state' => (string) ($destination['state'] ?? ''),
                'city' => (string) ($destination['city'] ?? ''),
                'neighborhood' => (string) ($destination['neighborhood'] ?? ''),
            ],
            'parcels' => [
                [
                    'weight' => (float) ($parcel['weight_kg'] ?? 1.0),
                    'length' => (float) ($parcel['length_cm'] ?? 30),
                    'width' => (float) ($parcel['width_cm'] ?? 22),
                    'height' => (float) ($parcel['height_cm'] ?? 5),
                ],
            ],
        ];

        $response = Http::withToken((string) config('shipping.soloenvios.api_key'))
            ->acceptJson()
            ->timeout(20)
            ->post($this->getBaseUrl().'/quotations', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Error cotizando en Solo Envíos: '.$response->body());
        }

        $data = $response->json();
        $quotationId = (string) (data_get($data, 'id') ?? data_get($data, 'data.id') ?? '');
        $rates = data_get($data, 'rates', data_get($data, 'data.rates', []));

        if (! is_array($rates)) {
            return [];
        }

        $normalized = [];
        foreach ($rates as $rate) {
            if (! is_array($rate)) {
                continue;
            }
            $total = (float) ($rate['total'] ?? $rate['amount'] ?? 0);
            if ($total <= 0) {
                continue;
            }

            $normalized[] = [
                'provider' => $this->getName(),
                'quotation_id' => $quotationId,
                'rate_id' => (string) ($rate['id'] ?? $rate['rate_id'] ?? ''),
                'carrier_code' => (string) ($rate['carrier_code'] ?? $rate['provider_name'] ?? $rate['carrier'] ?? ''),
                'carrier_name' => (string) ($rate['carrier_name'] ?? $rate['carrier'] ?? $rate['provider_name'] ?? 'Paquetería'),
                'service_name' => (string) ($rate['service_name'] ?? $rate['service_level'] ?? 'Estándar'),
                'service_code' => (string) ($rate['service_code'] ?? ''),
                'total' => $total,
                'currency' => (string) ($rate['currency'] ?? 'MXN'),
                'days' => isset($rate['days']) ? (int) $rate['days'] : null,
                'pickup' => (bool) ($rate['pickup'] ?? false),
            ];
        }

        return $normalized;
    }

    public function createShipment(
        string $rateId,
        array $origin,
        array $destination,
        array $parcel,
        array $meta = []
    ): array {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Solo Envíos aún no tiene credenciales configuradas.');
        }

        $payload = [
            'rate_id' => $rateId,
            'quotation_id' => $meta['quotation_id'] ?? null,
            'address_from' => $origin,
            'address_to' => $destination,
            'parcel' => $parcel,
        ];

        $response = Http::withToken((string) config('shipping.soloenvios.api_key'))
            ->acceptJson()
            ->timeout(25)
            ->post($this->getBaseUrl().'/shipments', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Error creando envío en Solo Envíos: '.$response->body());
        }

        $json = $response->json();
        $attrs = data_get($json, 'data.attributes', $json);

        return [
            'external_shipment_id' => (string) (data_get($json, 'data.id') ?? $attrs['id'] ?? ''),
            'tracking_number' => (string) ($attrs['tracking_number'] ?? ''),
            'tracking_url' => (string) ($attrs['tracking_url'] ?? ''),
            'label_url' => (string) ($attrs['label_url'] ?? ''),
            'status' => (string) ($attrs['status'] ?? 'label_created'),
            'raw' => is_array($json) ? $json : [],
        ];
    }

    public function getShipment(string $externalShipmentId): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Solo Envíos aún no tiene credenciales configuradas.');
        }

        $response = Http::withToken((string) config('shipping.soloenvios.api_key'))
            ->acceptJson()
            ->timeout(20)
            ->get($this->getBaseUrl()."/shipments/{$externalShipmentId}");

        if (! $response->successful()) {
            throw new RuntimeException('Error consultando envío en Solo Envíos: '.$response->body());
        }

        $json = $response->json();
        $attrs = data_get($json, 'data.attributes', $json);

        return [
            'external_shipment_id' => (string) (data_get($json, 'data.id') ?? $externalShipmentId),
            'tracking_number' => (string) ($attrs['tracking_number'] ?? ''),
            'tracking_url' => (string) ($attrs['tracking_url'] ?? ''),
            'label_url' => (string) ($attrs['label_url'] ?? ''),
            'status' => (string) ($attrs['status'] ?? 'label_created'),
            'events' => is_array($attrs['events'] ?? null) ? $attrs['events'] : [],
        ];
    }

    public function getTracking(string $trackingNumber, ?string $externalShipmentId = null): array
    {
        if ($externalShipmentId) {
            return $this->getShipment($externalShipmentId);
        }

        throw new RuntimeException('Solo Envíos requiere external_shipment_id para consultar rastreo.');
    }

    public function schedulePickup(
        array $origin,
        array $shipmentExternalIds,
        string $scheduledDate,
        string $timeFrom = '09:00',
        string $timeTo = '18:00',
        int $packagesCount = 1,
        float $totalWeightKg = 1.0
    ): array {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Solo Envíos aún no tiene credenciales configuradas.');
        }

        $response = Http::withToken((string) config('shipping.soloenvios.api_key'))
            ->acceptJson()
            ->timeout(20)
            ->post($this->getBaseUrl().'/pickups', [
                'shipment_ids' => array_values(array_filter($shipmentExternalIds)),
                'pickup_date' => $scheduledDate,
                'time_from' => $timeFrom,
                'time_to' => $timeTo,
                'total_packages' => max(1, $packagesCount),
                'total_weight' => max(0.5, $totalWeightKg),
                'address' => $origin,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Error programando recolección en Solo Envíos: '.$response->body());
        }

        $json = $response->json();

        return [
            'external_pickup_id' => (string) (data_get($json, 'data.id') ?? data_get($json, 'id') ?? ''),
            'status' => (string) (data_get($json, 'data.attributes.status') ?? data_get($json, 'status') ?? 'scheduled'),
            'raw' => is_array($json) ? $json : [],
        ];
    }
}
