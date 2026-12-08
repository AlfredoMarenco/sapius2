<?php

namespace App\Services\Shipping;

use App\Services\Shipping\Contracts\ShippingProviderInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SkydropxProvider implements ShippingProviderInterface
{
    public function getName(): string
    {
        return 'skydropx';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('shipping.skydropx.client_id', '')) !== ''
            && trim((string) config('shipping.skydropx.client_secret', '')) !== '';
    }

    public function isSandbox(): bool
    {
        return (bool) config('shipping.skydropx.sandbox', true);
    }

    public function getBaseUrl(): string
    {
        return $this->isSandbox()
            ? 'https://sb-pro.skydropx.com/api/v1'
            : 'https://pro.skydropx.com/api/v1';
    }

    public function getAccessToken(bool $forceRefresh = false): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Skydropx no tiene credenciales configuradas.');
        }

        $cacheKey = 'shipping.skydropx.token.'.($this->isSandbox() ? 'sandbox' : 'prod');

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return (string) Cache::remember($cacheKey, 6600, function () {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(20)
                ->post($this->getBaseUrl().'/oauth/token', [
                    'grant_type' => 'client_credentials',
                    'client_id' => config('shipping.skydropx.client_id'),
                    'client_secret' => config('shipping.skydropx.client_secret'),
                ]);

            if (! $response->successful()) {
                throw new RuntimeException('Error autenticando con Skydropx: '.$response->body());
            }

            $token = (string) $response->json('access_token', '');
            if ($token === '') {
                throw new RuntimeException('Skydropx no devolvió access_token.');
            }

            return $token;
        });
    }

    public function quote(array $origin, array $destination, array $parcel): array
    {
        $payload = [
            'quotation' => [
                'address_from' => $this->formatQuotationAddress($origin),
                'address_to' => $this->formatQuotationAddress($destination),
                'parcels' => [
                    [
                        'length' => (float) ($parcel['length_cm'] ?? $parcel['length'] ?? 30),
                        'width' => (float) ($parcel['width_cm'] ?? $parcel['width'] ?? 22),
                        'height' => (float) ($parcel['height_cm'] ?? $parcel['height'] ?? 5),
                        'weight' => (float) ($parcel['weight_kg'] ?? $parcel['weight'] ?? 1),
                    ],
                ],
            ],
        ];

        $response = $this->requestWithRetry('post', '/quotations', $payload);
        if (! $response->successful()) {
            throw new RuntimeException('Error cotizando en Skydropx: '.$response->body());
        }

        $data = $response->json();
        $quotationId = (string) ($data['id'] ?? data_get($data, 'data.id', ''));
        $isCompleted = (bool) ($data['is_completed'] ?? data_get($data, 'data.attributes.is_completed', false));

        $attempts = 0;
        while (! $isCompleted && $quotationId !== '' && $attempts < 5) {
            usleep(800000);
            $attempts++;

            $pollResponse = $this->requestWithRetry('get', "/quotations/{$quotationId}");
            if ($pollResponse->successful()) {
                $data = $pollResponse->json();
                $isCompleted = (bool) ($data['is_completed'] ?? data_get($data, 'data.attributes.is_completed', false));
            }
        }

        $rates = $data['rates'] ?? data_get($data, 'data.attributes.rates', []);
        if (! is_array($rates)) {
            return [];
        }

        $normalized = [];
        foreach ($rates as $rate) {
            if (! is_array($rate)) {
                continue;
            }

            $success = $rate['success'] ?? null;
            $errorMessages = $rate['error_messages'] ?? [];
            $total = (float) ($rate['total'] ?? $rate['amount'] ?? 0);

            $isValid = $success === true || ($success === null && $total > 0 && empty($errorMessages));
            if (! $isValid || $total <= 0) {
                continue;
            }

            $normalized[] = [
                'provider' => $this->getName(),
                'quotation_id' => $quotationId,
                'rate_id' => (string) ($rate['id'] ?? ''),
                'carrier_code' => (string) ($rate['provider_name'] ?? $rate['carrier_code'] ?? ''),
                'carrier_name' => (string) ($rate['provider_display_name'] ?? $rate['provider_name'] ?? $rate['carrier_name'] ?? 'Paquetería'),
                'service_name' => (string) ($rate['provider_service_name'] ?? $rate['service_level_name'] ?? $rate['service_name'] ?? 'Estándar'),
                'service_code' => (string) ($rate['provider_service_code'] ?? $rate['service_level_code'] ?? $rate['service_code'] ?? ''),
                'total' => $total,
                'currency' => (string) ($rate['currency_code'] ?? $rate['currency'] ?? 'MXN'),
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
        $payload = [
            'shipment' => [
                'rate_id' => $rateId,
                'printing_format' => 'standard',
                'address_from' => $this->formatShipmentAddress($origin),
                'address_to' => $this->formatShipmentAddress($destination),
                'packages' => [
                    [
                        'package_number' => '1',
                        'package_protected' => false,
                        'declared_value' => (float) ($parcel['declared_value'] ?? 500),
                        'consignment_note' => (string) ($parcel['sat_consignment_note'] ?? '55101500'),
                        'package_type' => (string) ($parcel['sat_package_type'] ?? '4G'),
                    ],
                ],
            ],
        ];

        $response = $this->requestWithRetry('post', '/shipments', $payload);
        if (! $response->successful()) {
            throw new RuntimeException('Error creando envío en Skydropx: '.$response->body());
        }

        $parsed = $this->parseShipmentResponse($response->json());
        $externalId = (string) ($parsed['external_shipment_id'] ?? '');

        $attempts = 0;
        while (
            $externalId !== ''
            && ($parsed['label_url'] === '' || $parsed['tracking_number'] === '')
            && $attempts < 4
        ) {
            sleep(1);
            $attempts++;

            $pollResponse = $this->requestWithRetry('get', "/shipments/{$externalId}");
            if ($pollResponse->successful()) {
                $parsed = $this->parseShipmentResponse($pollResponse->json());
            }
        }

        return $parsed;
    }

    public function getShipment(string $externalShipmentId): array
    {
        $response = $this->requestWithRetry('get', "/shipments/{$externalShipmentId}");
        if (! $response->successful()) {
            throw new RuntimeException('Error consultando envío en Skydropx: '.$response->body());
        }

        return $this->parseShipmentResponse($response->json());
    }

    public function getTracking(string $trackingNumber, ?string $externalShipmentId = null): array
    {
        $response = $this->requestWithRetry('get', '/shipments/tracking/'.urlencode($trackingNumber));
        if (! $response->successful() && $externalShipmentId) {
            return $this->getShipment($externalShipmentId);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Error consultando rastreo en Skydropx: '.$response->body());
        }

        $json = $response->json();
        $attributes = data_get($json, 'data.attributes', $json);

        return [
            'status' => (string) ($attributes['status'] ?? $attributes['tracking_status'] ?? 'label_created'),
            'tracking_number' => (string) ($attributes['tracking_number'] ?? $trackingNumber),
            'tracking_url' => (string) ($attributes['tracking_url_provider'] ?? $attributes['tracking_url'] ?? ''),
            'label_url' => (string) ($attributes['label_url'] ?? ''),
            'events' => is_array($attributes['events'] ?? null) ? $attributes['events'] : [],
        ];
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
        $payload = [
            'shipment_ids' => array_values(array_filter($shipmentExternalIds)),
            'pickup_date' => $scheduledDate,
            'time_from' => $timeFrom,
            'time_to' => $timeTo,
            'total_packages' => max(1, $packagesCount),
            'total_weight' => max(0.5, $totalWeightKg),
            'address' => $this->formatShipmentAddress($origin),
        ];

        $response = $this->requestWithRetry('post', '/pickups', $payload);
        if (! $response->successful()) {
            throw new RuntimeException('Error programando recolección en Skydropx: '.$response->body());
        }

        $json = $response->json();

        return [
            'external_pickup_id' => (string) (data_get($json, 'data.id') ?? data_get($json, 'id') ?? ''),
            'status' => (string) (data_get($json, 'data.attributes.status') ?? data_get($json, 'status') ?? 'scheduled'),
            'raw' => is_array($json) ? $json : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, string>
     */
    private function formatQuotationAddress(array $address): array
    {
        return [
            'country_code' => strtoupper((string) ($address['country_code'] ?? 'MX')),
            'postal_code' => (string) ($address['postal_code'] ?? ''),
            'area_level1' => (string) ($address['state'] ?? $address['area_level1'] ?? ''),
            'area_level2' => (string) ($address['city'] ?? $address['area_level2'] ?? ''),
            'area_level3' => (string) ($address['neighborhood'] ?? $address['area_level3'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, string>
     */
    private function formatShipmentAddress(array $address): array
    {
        $street = trim((string) ($address['street'] ?? $address['street1'] ?? ''));
        $ext = trim((string) ($address['ext_number'] ?? ''));
        $int = trim((string) ($address['int_number'] ?? ''));

        $street1 = trim($street.($ext !== '' ? ' #'.$ext : '').($int !== '' ? ' Int. '.$int : ''));

        return [
            'street1' => $street1 !== '' ? $street1 : 'Domicilio conocido',
            'country_code' => strtoupper((string) ($address['country_code'] ?? 'MX')),
            'postal_code' => (string) ($address['postal_code'] ?? ''),
            'area_level1' => (string) ($address['state'] ?? $address['area_level1'] ?? ''),
            'area_level2' => (string) ($address['city'] ?? $address['area_level2'] ?? ''),
            'area_level3' => (string) ($address['neighborhood'] ?? $address['area_level3'] ?? ''),
            'name' => (string) ($address['name'] ?? 'Destinatario'),
            'company' => (string) ($address['company'] ?? 'Particular'),
            'phone' => (string) ($address['phone'] ?? '9990000000'),
            'email' => (string) ($address['email'] ?? 'envios@sapius.mx'),
            'reference' => trim((string) ($address['reference'] ?? $address['references'] ?? '')) ?: 'Domicilio particular',
        ];
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function parseShipmentResponse(array $json): array
    {
        $data = $json['data'] ?? $json;
        $attributes = $data['attributes'] ?? $data;
        $included = $json['included'] ?? [];

        $labelUrl = (string) ($attributes['label_url'] ?? '');
        $trackingNumber = (string) ($attributes['tracking_number'] ?? '');
        $trackingUrl = (string) ($attributes['tracking_url_provider'] ?? $attributes['tracking_url'] ?? '');
        $status = (string) ($attributes['workflow_status'] ?? $attributes['status'] ?? 'label_created');
        $events = is_array($attributes['events'] ?? null) ? $attributes['events'] : [];

        if (is_array($included)) {
            foreach ($included as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $itemAttrs = $item['attributes'] ?? [];
                if ($labelUrl === '' && ! empty($itemAttrs['label_url'])) {
                    $labelUrl = (string) $itemAttrs['label_url'];
                }
                if ($trackingNumber === '' && ! empty($itemAttrs['tracking_number'])) {
                    $trackingNumber = (string) $itemAttrs['tracking_number'];
                }
                if ($trackingUrl === '' && ! empty($itemAttrs['tracking_url_provider'])) {
                    $trackingUrl = (string) $itemAttrs['tracking_url_provider'];
                }
            }
        }

        return [
            'external_shipment_id' => (string) ($data['id'] ?? $attributes['id'] ?? ''),
            'status' => $status,
            'tracking_number' => $trackingNumber,
            'tracking_url' => $trackingUrl,
            'label_url' => $labelUrl,
            'events' => $events,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requestWithRetry(string $method, string $uri, array $payload = []): Response
    {
        $response = $this->httpClient($this->getAccessToken())->{$method}(
            $this->getBaseUrl().$uri,
            $payload
        );

        if ($response->status() === 401) {
            $response = $this->httpClient($this->getAccessToken(true))->{$method}(
                $this->getBaseUrl().$uri,
                $payload
            );
        }

        return $response;
    }

    private function httpClient(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->acceptJson()
            ->asJson()
            ->timeout(30);
    }
}
