<?php

namespace App\Services\Shipping\Contracts;

interface ShippingProviderInterface
{
    public function getName(): string;

    public function isConfigured(): bool;

    public function isSandbox(): bool;

    /**
     * @param  array<string, mixed>  $origin
     * @param  array<string, mixed>  $destination
     * @param  array<string, mixed>  $parcel
     * @return array<int, array<string, mixed>>
     */
    public function quote(array $origin, array $destination, array $parcel): array;

    /**
     * @param  array<string, mixed>  $origin
     * @param  array<string, mixed>  $destination
     * @param  array<string, mixed>  $parcel
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function createShipment(
        string $rateId,
        array $origin,
        array $destination,
        array $parcel,
        array $meta = []
    ): array;

    /**
     * @return array<string, mixed>
     */
    public function getShipment(string $externalShipmentId): array;

    /**
     * @return array<string, mixed>
     */
    public function getTracking(string $trackingNumber, ?string $externalShipmentId = null): array;

    /**
     * @param  array<string, mixed>  $origin
     * @param  array<int, string>  $shipmentExternalIds
     * @return array<string, mixed>
     */
    public function schedulePickup(
        array $origin,
        array $shipmentExternalIds,
        string $scheduledDate,
        string $timeFrom = '09:00',
        string $timeTo = '18:00',
        int $packagesCount = 1,
        float $totalWeightKg = 1.0
    ): array;
}
