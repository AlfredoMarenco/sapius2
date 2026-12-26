<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Catálogo de universidades de Yucatán habilitadas para entrega presencial local (tabla `yucatan_delivery_universities`).
 */
class YucatanDeliveryUniversity extends Model
{
    protected $table = 'yucatan_delivery_universities';

    protected $fillable = [
        'name',
        'short_name',
        'city',
        'is_local_delivery',
        'delivery_point',
        'planned_delivery_at',
        'delivery_time_window',
        'delivery_instructions',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_local_delivery' => 'boolean',
            'is_active' => 'boolean',
            'planned_delivery_at' => 'datetime',
        ];
    }

    public static function ensureDefaultUniversitiesExist(): void
    {
        if (! Schema::hasTable('yucatan_delivery_universities')) {
            return;
        }

        if (static::query()->exists()) {
            return;
        }

        $defaults = [
            ['name' => 'Universidad Autónoma de Yucatán (UADY)', 'short_name' => 'UADY', 'city' => 'Mérida'],
            ['name' => 'Universidad Anáhuac Mayab', 'short_name' => 'Anáhuac Mayab', 'city' => 'Mérida'],
            ['name' => 'Universidad Modelo', 'short_name' => 'Modelo', 'city' => 'Mérida'],
            ['name' => 'Universidad del Valle de México (UVM Mérida)', 'short_name' => 'UVM Mérida', 'city' => 'Mérida'],
            ['name' => 'Universidad Vizcaya de las Américas (Mérida)', 'short_name' => 'Vizcaya Mérida', 'city' => 'Mérida'],
            ['name' => 'Universidad Latino', 'short_name' => 'Latino', 'city' => 'Mérida'],
            ['name' => 'Centro Universitario Felipe Carrillo Puerto', 'short_name' => 'Felipe Carrillo', 'city' => 'Mérida'],
            ['name' => 'Instituto Universitario de Investigaciones en Ciencias de la Salud (IUNIS)', 'short_name' => 'IUNIS', 'city' => 'Mérida'],
            ['name' => 'Centro Educativo Rodríguez Tamayo (CERT Ticul)', 'short_name' => 'CERT Ticul', 'city' => 'Ticul'],
            ['name' => 'Universidad Marista de Mérida', 'short_name' => 'Marista', 'city' => 'Mérida'],
        ];

        foreach ($defaults as $row) {
            static::query()->firstOrCreate(
                ['name' => $row['name']],
                array_merge($row, [
                    'is_local_delivery' => true,
                    'is_active' => true,
                ])
            );
        }
    }

    public static function matchByName(?string $rawName): ?self
    {
        if (! Schema::hasTable('yucatan_delivery_universities')) {
            return null;
        }

        $needle = self::normalize($rawName);
        if ($needle === '') {
            return null;
        }

        $universities = static::query()
            ->where('is_active', true)
            ->where('is_local_delivery', true)
            ->get();

        $yucatanUniqueKeywords = [
            'uady',
            'autonoma de yucatan',
            'anahuac mayab',
            'marista de merida',
            'universidad modelo',
            'modelo merida',
            'uvm merida',
            'vizcaya de las americas merida',
            'latino de merida',
            'iunis',
            'cert merida',
            'republica de mexico',
            'tecnologico de merida',
            'itmerida',
            'utm merida',
        ];
        $yucatanLocations = ['merida', 'yucatan', 'mayab', 'ticul', 'valladolid', 'progreso'];
        $hasYucatanQualifier = false;
        foreach ($yucatanLocations as $loc) {
            if (str_contains($needle, $loc)) {
                $hasYucatanQualifier = true;
                break;
            }
        }

        foreach ($universities as $uni) {
            $nameNorm = self::normalize($uni->name);
            $shortNorm = self::normalize($uni->short_name);

            if ($needle === $nameNorm || (strlen($shortNorm) >= 4 && $needle === $shortNorm)) {
                return $uni;
            }

            foreach ($yucatanUniqueKeywords as $kw) {
                if (str_contains($needle, $kw) && (str_contains($nameNorm, $kw) || str_contains($shortNorm, $kw))) {
                    return $uni;
                }
            }

            if ($hasYucatanQualifier) {
                $baseName = trim((string) preg_replace('/\b(merida|yucatan|mayab|campus|plantel|de|la|el|universidad)\b/', '', $nameNorm));
                $baseName = trim(preg_replace('/\s+/', ' ', $baseName) ?? '');
                if (strlen($baseName) >= 5 && str_contains($needle, $baseName)) {
                    return $uni;
                }
            }
        }

        return null;
    }

    private static function normalize(?string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::ascii(mb_strtolower((string) $value))) ?? '');
    }
}
