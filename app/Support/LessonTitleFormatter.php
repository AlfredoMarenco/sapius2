<?php

namespace App\Support;

/**
 * Normaliza títulos de módulos, lecciones y clases a formato oración (Sentence case UTF-8):
 * primera letra alfabética en mayúscula y el resto en minúsculas, preservando siglas oficiales.
 */
final class LessonTitleFormatter
{
    /**
     * Siglas académicas, médicas y normativas que conservan mayúsculas cuando aparecen como palabra completa.
     *
     * @var array<string, string>
     */
    private const PRESERVED_TERMS = [
        'nom' => 'NOM',
        'nmx' => 'NMX',
        'normex' => 'NORMEX',
        'ssa' => 'SSA',
        'ssa1' => 'SSA1',
        'ssa2' => 'SSA2',
        'ssa3' => 'SSA3',
        'ecol' => 'ECOL',
        'egel' => 'EGEL',
        'exani' => 'EXANI',
        'ceneval' => 'CENEVAL',
        'enarm' => 'ENARM',
        'foda' => 'FODA',
        'smart' => 'SMART',
        'pes' => 'PES',
        'ncpt' => 'NCPT',
        'vih' => 'VIH',
        'sida' => 'SIDA',
        'imc' => 'IMC',
        'adn' => 'ADN',
        'arn' => 'ARN',
        'atp' => 'ATP',
        'oms' => 'OMS',
        'ops' => 'OPS',
        'fao' => 'FAO',
        'unicef' => 'UNICEF',
        'ensanut' => 'ENSANUT',
        'issste' => 'ISSSTE',
        'imss' => 'IMSS',
        'unam' => 'UNAM',
        'ipn' => 'IPN',
        'uvm' => 'UVM',
        'edn' => 'EDN',
        'pdf' => 'PDF',
        'sat' => 'SAT',
        'cfdi' => 'CFDI',
        'msi' => 'MSI',
        'ia' => 'IA',
        'sapius' => 'Sapius',
    ];

    public static function format(?string $title): string
    {
        if ($title === null) {
            return '';
        }

        $normalized = preg_replace('/\s+/u', ' ', trim($title)) ?? trim($title);
        if ($normalized === '') {
            return '';
        }

        $lower = mb_strtolower($normalized, 'UTF-8');

        // Subir a mayúscula únicamente el primer carácter alfabético Unicode del título
        $formatted = preg_replace_callback(
            '/\p{L}/u',
            static fn (array $m): string => mb_strtoupper($m[0], 'UTF-8'),
            $lower,
            1
        ) ?? $lower;

        // Restaurar siglas académicas/normativas conocidas por palabra completa Unicode
        $formatted = preg_replace_callback(
            '/[\p{L}\p{N}]+/u',
            static function (array $m): string {
                $key = mb_strtolower($m[0], 'UTF-8');

                return self::PRESERVED_TERMS[$key] ?? $m[0];
            },
            $formatted
        ) ?? $formatted;

        // Casos normativos con letra clasificadora aislada (ej. "NMX - F - 605", "distintivo H")
        $formatted = preg_replace_callback(
            '/\bNMX(\s*[-–—]\s*)f(?=\s*[-–—])/u',
            static fn (array $m): string => 'NMX'.$m[1].'F',
            $formatted
        ) ?? $formatted;

        $formatted = preg_replace_callback(
            '/\b(distintivo\s+)h\b/iu',
            static fn (array $m): string => $m[1].'H',
            $formatted
        ) ?? $formatted;

        return $formatted;
    }
}
