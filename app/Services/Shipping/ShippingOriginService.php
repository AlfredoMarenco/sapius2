<?php

namespace App\Services\Shipping;

use Illuminate\Support\Facades\File;

class ShippingOriginService
{
    private const STORAGE_RELATIVE_PATH = 'app/config/shipping_origin.json';

    /**
     * @return array<string, string>
     */
    public function getOrigin(): array
    {
        $defaults = $this->defaultOrigin();
        $path = storage_path(self::STORAGE_RELATIVE_PATH);

        if (! File::exists($path)) {
            return $defaults;
        }

        $decoded = json_decode((string) File::get($path), true);
        if (! is_array($decoded)) {
            return $defaults;
        }

        return array_merge($defaults, array_filter(
            $decoded,
            fn ($value) => $value !== null && $value !== ''
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function saveOrigin(array $data): array
    {
        $origin = array_merge($this->defaultOrigin(), [
            'name' => trim((string) ($data['name'] ?? '')),
            'company' => trim((string) ($data['company'] ?? 'Sapius')),
            'phone' => trim((string) ($data['phone'] ?? '')),
            'email' => trim((string) ($data['email'] ?? '')),
            'street' => trim((string) ($data['street'] ?? '')),
            'ext_number' => trim((string) ($data['ext_number'] ?? '')),
            'int_number' => trim((string) ($data['int_number'] ?? '')),
            'neighborhood' => trim((string) ($data['neighborhood'] ?? '')),
            'postal_code' => trim((string) ($data['postal_code'] ?? '')),
            'city' => trim((string) ($data['city'] ?? '')),
            'state' => trim((string) ($data['state'] ?? '')),
            'country_code' => strtoupper(trim((string) ($data['country_code'] ?? 'MX'))) ?: 'MX',
        ]);

        $path = storage_path(self::STORAGE_RELATIVE_PATH);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($origin, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $origin;
    }

    /**
     * @return array<string, string>
     */
    private function defaultOrigin(): array
    {
        $envOrigin = (array) config('shipping.origin', []);

        return [
            'name' => trim((string) ($envOrigin['name'] ?? '')) ?: 'Sapius Capacitación',
            'company' => trim((string) ($envOrigin['company'] ?? '')) ?: 'Sapius',
            'phone' => trim((string) ($envOrigin['phone'] ?? '')) ?: '9990000000',
            'email' => trim((string) ($envOrigin['email'] ?? '')) ?: 'envios@sapius.mx',
            'street' => trim((string) ($envOrigin['street'] ?? '')) ?: 'Calle 60',
            'ext_number' => trim((string) ($envOrigin['ext_number'] ?? '')) ?: '100',
            'int_number' => trim((string) ($envOrigin['int_number'] ?? '')),
            'neighborhood' => trim((string) ($envOrigin['neighborhood'] ?? '')) ?: 'Centro',
            'postal_code' => trim((string) ($envOrigin['postal_code'] ?? '')) ?: '97000',
            'city' => trim((string) ($envOrigin['city'] ?? '')) ?: 'Mérida',
            'state' => trim((string) ($envOrigin['state'] ?? '')) ?: 'Yucatán',
            'country_code' => strtoupper(trim((string) ($envOrigin['country_code'] ?? 'MX'))) ?: 'MX',
        ];
    }
}
