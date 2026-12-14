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

    public function getHostUrl(): string
    {
        $configured = trim((string) config('shipping.skydropx.base_url', ''));
        if ($configured !== '') {
            $normalized = rtrim($configured, '/');
            $normalized = preg_replace('#/api/v[12]$#i', '', $normalized) ?? $normalized;

            return rtrim($normalized, '/');
        }

        return $this->isSandbox()
            ? 'https://sb-pro.skydropx.com'
            : 'https://pro.skydropx.com';
    }

    public function getBaseUrl(): string
    {
        return $this->getHostUrl().'/api/v1';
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
        $quotation = [
            'address_from' => $this->formatQuotationAddress($origin),
            'address_to' => $this->formatQuotationAddress($destination),
            'parcels' => [
                [
                    'length' => max(1, (int) round((float) ($parcel['length_cm'] ?? $parcel['length'] ?? 30))),
                    'width' => max(1, (int) round((float) ($parcel['width_cm'] ?? $parcel['width'] ?? 22))),
                    'height' => max(1, (int) round((float) ($parcel['height_cm'] ?? $parcel['height'] ?? 5))),
                    'weight' => max(1.0, round((float) ($parcel['weight_kg'] ?? $parcel['weight'] ?? 1), 2)),
                ],
            ],
        ];

        $allowedCarriers = config('shipping.allowed_carriers', []);
        if (is_array($allowedCarriers) && $allowedCarriers !== []) {
            $quotation['requested_carriers'] = array_values(array_filter(array_map(
                fn ($c) => strtolower(trim((string) $c)),
                $allowedCarriers
            )));
        }

        $response = $this->requestWithRetry('post', $this->getBaseUrl().'/quotations', [
            'quotation' => $quotation,
        ]);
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

            $pollResponse = $this->requestWithRetry('get', $this->getBaseUrl()."/quotations/{$quotationId}");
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
        $printingFormat = strtolower(trim((string) config('shipping.skydropx.printing_format', 'standard')));
        if (! in_array($printingFormat, ['standard', 'thermal'], true)) {
            $printingFormat = 'standard';
        }

        $payload = [
            'shipment' => [
                'rate_id' => $rateId,
                'unique_shipment' => true,
                'printing_format' => $printingFormat,
                'address_from' => $this->formatShipmentAddress($origin, 30, 'Sapius Capacitación'),
                'address_to' => $this->formatShipmentAddress($destination, 40, 'Destinatario'),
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

        $response = $this->requestWithRetry('post', $this->getBaseUrl().'/shipments', $payload);
        if (! $response->successful()) {
            throw new RuntimeException('Error creando envío en Skydropx: '.$response->body());
        }

        $parsed = $this->parseShipmentResponse($response->json());
        $externalId = (string) ($parsed['external_shipment_id'] ?? '');

        $attempts = 0;
        while (
            $externalId !== ''
            && ($parsed['label_url'] === '' || $parsed['tracking_number'] === '')
            && $parsed['status'] !== 'failed'
            && $attempts < 4
        ) {
            sleep(1);
            $attempts++;

            $pollResponse = $this->requestWithRetry('get', $this->getBaseUrl()."/shipments/{$externalId}");
            if ($pollResponse->successful()) {
                $parsed = $this->parseShipmentResponse($pollResponse->json());
            }
        }

        return $parsed;
    }

    public function getShipment(string $externalShipmentId): array
    {
        $response = $this->requestWithRetry('get', $this->getBaseUrl()."/shipments/{$externalShipmentId}");
        if (! $response->successful()) {
            throw new RuntimeException('Error consultando envío en Skydropx: '.$response->body());
        }

        return $this->parseShipmentResponse($response->json(), false);
    }

    public function getTracking(string $trackingNumber, ?string $externalShipmentId = null, ?string $carrierName = null): array
    {
        $shipmentData = [];
        if ($externalShipmentId && ! $carrierName) {
            try {
                $shipmentData = $this->getShipment($externalShipmentId);
                $carrierName = $shipmentData['carrier_name'] ?? null;
            } catch (RuntimeException) {
                $shipmentData = [];
            }
        }

        if ($trackingNumber !== '' && $carrierName) {
            $query = http_build_query([
                'tracking_number' => $trackingNumber,
                'carrier_name' => strtolower(trim($carrierName)),
            ]);

            $response = $this->requestWithRetry('get', $this->getBaseUrl().'/shipments/tracking?'.$query);
            if ($response->successful()) {
                $json = $response->json();
                $rawEvents = data_get($json, 'data', []);
                if (is_array($rawEvents) && $rawEvents !== []) {
                    $events = array_values(array_map(function ($ev) {
                        $attrs = is_array($ev) ? ($ev['attributes'] ?? $ev) : [];

                        return [
                            'status' => (string) ($attrs['status'] ?? ''),
                            'description' => (string) ($attrs['description'] ?? ''),
                            'location' => (string) ($attrs['location'] ?? ''),
                            'date' => (string) ($attrs['created_at'] ?? $attrs['date'] ?? ''),
                        ];
                    }, $rawEvents));

                    return [
                        'status' => (string) ($shipmentData['status'] ?? ($events[0]['status'] ?? 'label_created')),
                        'tracking_number' => (string) ($shipmentData['tracking_number'] ?? $trackingNumber),
                        'tracking_url' => (string) ($shipmentData['tracking_url'] ?? ''),
                        'label_url' => (string) ($shipmentData['label_url'] ?? ''),
                        'events' => $events,
                    ];
                }
            }
        }

        // Legacy fallback (/shipments/tracking/{trackingNumber}) or shipment details
        if ($trackingNumber !== '') {
            $response = $this->requestWithRetry('get', $this->getBaseUrl().'/shipments/tracking/'.urlencode($trackingNumber));
            if ($response->successful()) {
                $json = $response->json();
                $attributes = data_get($json, 'data.attributes', $json);

                return [
                    'status' => (string) ($attributes['status'] ?? $attributes['tracking_status'] ?? ($shipmentData['status'] ?? 'label_created')),
                    'tracking_number' => (string) ($attributes['tracking_number'] ?? $trackingNumber),
                    'tracking_url' => (string) ($attributes['tracking_url_provider'] ?? $attributes['tracking_url'] ?? ($shipmentData['tracking_url'] ?? '')),
                    'label_url' => (string) ($attributes['label_url'] ?? ($shipmentData['label_url'] ?? '')),
                    'events' => is_array($attributes['events'] ?? null) ? $attributes['events'] : ($shipmentData['events'] ?? []),
                ];
            }

            if ($shipmentData !== []) {
                return $shipmentData;
            }

            throw new RuntimeException('Error consultando rastreo en Skydropx: '.$response->body());
        }

        if ($shipmentData !== []) {
            return $shipmentData;
        }

        throw new RuntimeException('Skydropx requiere tracking_number o external_shipment_id para consultar rastreo.');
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
        $cleanIds = array_values(array_filter($shipmentExternalIds));
        $scheduledFrom = strlen($scheduledDate) > 10 ? $scheduledDate : "{$scheduledDate} {$timeFrom}:00";
        $scheduledTo = strlen($scheduledDate) > 10 ? $scheduledDate : "{$scheduledDate} {$timeTo}:00";

        $payloadV2 = [
            'pickup' => [
                'shipment_ids' => $cleanIds,
                'packages' => max(1, $packagesCount),
                'total_weight' => (string) round(max(0.5, $totalWeightKg), 2),
                'scheduled_from' => $scheduledFrom,
                'scheduled_to' => $scheduledTo,
                'include_manifest' => true,
            ],
        ];

        $response = $this->requestWithRetry('post', $this->getHostUrl().'/api/v2/pickups', $payloadV2);

        if (! $response->successful() && ! empty($cleanIds)) {
            $payloadV1 = [
                'pickup' => [
                    'reference_shipment_id' => $cleanIds[0],
                    'packages' => max(1, $packagesCount),
                    'total_weight' => (string) round(max(0.5, $totalWeightKg), 2),
                    'scheduled_from' => $scheduledFrom,
                    'scheduled_to' => $scheduledTo,
                ],
            ];
            $response = $this->requestWithRetry('post', $this->getBaseUrl().'/pickups', $payloadV1);
        }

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
            'country_code' => strtoupper((string) ($address['country_code'] ?? 'MX')) ?: 'MX',
            'postal_code' => (string) ($address['postal_code'] ?? ''),
            'area_level1' => (string) ($address['state'] ?? $address['area_level1'] ?? ''),
            'area_level2' => (string) ($address['city'] ?? $address['area_level2'] ?? ''),
            'area_level3' => (string) ($address['neighborhood'] ?? $address['area_level3'] ?? '') ?: 'Centro',
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, string>
     */
    private function formatShipmentAddress(array $address, int $referenceMaxLength = 30, string $defaultName = 'Destinatario'): array
    {
        $street = trim((string) ($address['street'] ?? $address['street1'] ?? ''));
        $ext = trim((string) ($address['ext_number'] ?? ''));
        $int = trim((string) ($address['int_number'] ?? ''));

        $street1 = trim($street.($ext !== '' ? ' #'.$ext : '').($int !== '' ? ' Int. '.$int : ''));
        $street1 = mb_substr($street1 !== '' ? $street1 : 'Domicilio conocido', 0, 45);

        $name = mb_substr(trim((string) ($address['name'] ?? '')) ?: $defaultName, 0, 30);
        $company = mb_substr(trim((string) ($address['company'] ?? '')) ?: 'Particular', 0, 60);
        $phone = trim((string) ($address['phone'] ?? '')) ?: '9990000000';
        $email = trim((string) ($address['email'] ?? '')) ?: 'envios@sapius.mx';
        $rawReference = trim((string) ($address['reference'] ?? $address['references'] ?? '')) ?: 'Domicilio particular';

        $formatted = [
            'street1' => $street1,
            'name' => $name,
            'company' => $company,
            'phone' => $phone,
            'email' => $email,
            'reference' => mb_substr($rawReference, 0, $referenceMaxLength),
        ];

        if (mb_strlen($rawReference) > $referenceMaxLength) {
            $formatted['further_information'] = mb_substr($rawReference, 0, 70);
        }

        return $formatted;
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function parseShipmentResponse(array $json, bool $throwOnFailed = true): array
    {
        $data = $json['data'] ?? $json;
        $attributes = $data['attributes'] ?? $data;
        $included = $json['included'] ?? [];

        $status = (string) ($attributes['workflow_status'] ?? $attributes['status'] ?? 'label_created');
        $errorDetail = $attributes['error_detail'] ?? null;

        if ($throwOnFailed && $status === 'failed') {
            $msg = is_array($errorDetail)
                ? (string) ($errorDetail['error_message_detail'] ?? $errorDetail['error_message'] ?? 'Error al generar la guía en Skydropx.')
                : 'Error al generar la guía en Skydropx.';

            throw new RuntimeException($msg);
        }

        $labelUrl = (string) ($attributes['label_url'] ?? '');
        $trackingNumber = (string) ($attributes['tracking_number'] ?? $attributes['master_tracking_number'] ?? '');
        $trackingUrl = (string) ($attributes['tracking_url_provider'] ?? $attributes['tracking_url'] ?? '');
        $carrierName = (string) ($attributes['carrier_name'] ?? '');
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
                if (! empty($itemAttrs['tracking_status']) && $status === 'success') {
                    $status = (string) $itemAttrs['tracking_status'];
                }
            }
        }

        return [
            'external_shipment_id' => (string) ($data['id'] ?? $attributes['id'] ?? ''),
            'status' => $status,
            'carrier_name' => $carrierName,
            'tracking_number' => $trackingNumber,
            'tracking_url' => $trackingUrl,
            'label_url' => $labelUrl,
            'events' => $events,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requestWithRetry(string $method, string $url, array $payload = []): Response
    {
        $response = $this->httpClient($this->getAccessToken())->{$method}($url, $payload);

        if ($response->status() === 401) {
            $response = $this->httpClient($this->getAccessToken(true))->{$method}($url, $payload);
        } elseif ($response->status() === 429) {
            usleep(600000);
            $response = $this->httpClient($this->getAccessToken())->{$method}($url, $payload);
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
