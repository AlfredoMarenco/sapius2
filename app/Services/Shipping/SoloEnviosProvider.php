<?php

namespace App\Services\Shipping;

use App\Services\Shipping\Contracts\ShippingProviderInterface;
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

    public function quote(array $origin, array $destination, array $parcel): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        // Listo para conectar cuando lleguen credenciales oficiales de Solo Envíos.
        return [];
    }

    public function createShipment(
        string $rateId,
        array $origin,
        array $destination,
        array $parcel,
        array $meta = []
    ): array {
        throw new RuntimeException('Solo Envíos aún no tiene credenciales configuradas.');
    }

    public function getShipment(string $externalShipmentId): array
    {
        throw new RuntimeException('Solo Envíos aún no tiene credenciales configuradas.');
    }

    public function getTracking(string $trackingNumber, ?string $externalShipmentId = null): array
    {
        throw new RuntimeException('Solo Envíos aún no tiene credenciales configuradas.');
    }
}
