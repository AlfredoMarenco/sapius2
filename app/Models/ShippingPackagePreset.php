<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Plantilla de caja/paquete (peso, dimensiones y claves SAT) para cotizar envíos (tabla `shipping_package_presets`).
 */
class ShippingPackagePreset extends Model
{
    protected $table = 'shipping_package_presets';

    protected $fillable = [
        'name',
        'description',
        'weight_kg',
        'length_cm',
        'width_cm',
        'height_cm',
        'sat_consignment_note',
        'sat_package_type',
        'declared_value',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'float',
            'length_cm' => 'float',
            'width_cm' => 'float',
            'height_cm' => 'float',
            'declared_value' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public static function ensureDefaultExists(): ?self
    {
        if (! Schema::hasTable('shipping_package_presets')) {
            return null;
        }

        $preset = static::query()->where('is_active', true)->orderBy('id')->first();
        if ($preset) {
            return $preset;
        }

        $default = static::query()->firstOrCreate(
            ['name' => 'Kit Estándar Sapius'],
            [
                'description' => 'Paquete estándar de material didáctico (30x23x8 cm, 1 kg)',
                'weight_kg' => 1.00,
                'length_cm' => 30.00,
                'width_cm' => 23.00,
                'height_cm' => 8.00,
                'sat_consignment_note' => '55101500',
                'sat_package_type' => '4G',
                'declared_value' => 500.00,
                'is_active' => true,
            ]
        );

        static::query()->firstOrCreate(
            ['name' => 'Kit EGEL Medicina'],
            [
                'description' => 'Paquete escolar EGEL Medicina (32x25x10 cm, 1.8 kg)',
                'weight_kg' => 1.80,
                'length_cm' => 32.00,
                'width_cm' => 25.00,
                'height_cm' => 10.00,
                'sat_consignment_note' => '55101500',
                'sat_package_type' => '4G',
                'declared_value' => 700.00,
                'is_active' => true,
            ]
        );

        static::query()->firstOrCreate(
            ['name' => 'Kit EGEL Nutrición'],
            [
                'description' => 'Paquete escolar EGEL Nutrición (30x23x8 cm, 1.3 kg)',
                'weight_kg' => 1.30,
                'length_cm' => 30.00,
                'width_cm' => 23.00,
                'height_cm' => 8.00,
                'sat_consignment_note' => '55101500',
                'sat_package_type' => '4G',
                'declared_value' => 600.00,
                'is_active' => true,
            ]
        );

        return $default;
    }
}
