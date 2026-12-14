<?php

namespace App\Support;

class SatCatalogs
{
    public const REGIMENES_FISCALES = [
        '601' => ['label' => 'General de Ley Personas Morales', 'fisica' => false, 'moral' => true],
        '603' => ['label' => 'Personas Morales con Fines no Lucrativos', 'fisica' => false, 'moral' => true],
        '605' => ['label' => 'Sueldos y Salarios e Ingresos Asimilados a Salarios', 'fisica' => true, 'moral' => false],
        '606' => ['label' => 'Arrendamiento', 'fisica' => true, 'moral' => false],
        '607' => ['label' => 'Régimen de Enajenación o Adquisición de Bienes', 'fisica' => true, 'moral' => false],
        '608' => ['label' => 'Demás ingresos', 'fisica' => true, 'moral' => false],
        '610' => ['label' => 'Residentes en el Extranjero sin Establecimiento Permanente en México', 'fisica' => true, 'moral' => true],
        '611' => ['label' => 'Ingresos por Dividendos (socios y accionistas)', 'fisica' => true, 'moral' => false],
        '612' => ['label' => 'Personas Físicas con Actividades Empresariales y Profesionales', 'fisica' => true, 'moral' => false],
        '614' => ['label' => 'Ingresos por intereses', 'fisica' => true, 'moral' => false],
        '615' => ['label' => 'Régimen de los ingresos por obtención de premios', 'fisica' => true, 'moral' => false],
        '616' => ['label' => 'Sin obligaciones fiscales', 'fisica' => true, 'moral' => false],
        '620' => ['label' => 'Sociedades Cooperativas de Producción que optan por diferir sus ingresos', 'fisica' => false, 'moral' => true],
        '621' => ['label' => 'Incorporación Fiscal', 'fisica' => true, 'moral' => false],
        '622' => ['label' => 'Actividades Agrícolas, Ganaderas, Silvícolas y Pesqueras', 'fisica' => true, 'moral' => true],
        '623' => ['label' => 'Opcional para Grupos de Sociedades', 'fisica' => false, 'moral' => true],
        '624' => ['label' => 'Coordinados', 'fisica' => false, 'moral' => true],
        '625' => ['label' => 'Régimen de las Actividades Empresariales con ingresos a través de Plataformas Tecnológicas', 'fisica' => true, 'moral' => false],
        '626' => ['label' => 'Régimen Simplificado de Confianza (RESICO)', 'fisica' => true, 'moral' => true],
    ];

    public const USOS_CFDI = [
        'G03' => 'Gastos en general',
        'D10' => 'Pagos por servicios educativos (colegiaturas)',
        'S01' => 'Sin efectos fiscales',
        'G01' => 'Adquisición de mercancías',
        'I04' => 'Equipo de cómputo y accesorios',
        'I08' => 'Otra maquinaria y equipo',
        'CP01' => 'Pagos',
    ];

    public const FORMAS_PAGO = [
        '04' => 'Tarjeta de crédito',
        '28' => 'Tarjeta de débito',
        '03' => 'Transferencia electrónica de fondos (SPEI)',
        '01' => 'Efectivo / OXXO',
        '99' => 'Por definir',
    ];

    public const MOTIVOS_CANCELACION = [
        '01' => '01 - Comprobante emitido con errores con relación (requiere UUID sustituto)',
        '02' => '02 - Comprobante emitido con errores sin relación',
        '03' => '03 - No se llevó a cabo la operación',
        '04' => '04 - Operación nominativa relacionada en una factura global',
    ];

    public static function normalizeRfc(string $rfc): string
    {
        return strtoupper(preg_replace('/[\s\-]+/', '', trim($rfc)) ?? '');
    }

    public static function isValidRfc(string $rfc): bool
    {
        $clean = self::normalizeRfc($rfc);

        return (bool) preg_match('/^([A-ZÑ&]{3,4})\d{6}([A-Z0-9]{3})$/', $clean);
    }

    public static function detectPersonTypeFromRfc(string $rfc): string
    {
        $clean = self::normalizeRfc($rfc);

        return strlen($clean) === 12 ? 'moral' : 'fisica';
    }

    public static function normalizeLegalName(string $name, ?string $rfc = null): string
    {
        $upper = mb_strtoupper(trim($name), 'UTF-8');
        $collapsed = preg_replace('/\s+/', ' ', $upper) ?? $upper;

        $isMoral = $rfc !== null && strlen(self::normalizeRfc($rfc)) === 12;
        if ($isMoral) {
            $patterns = [
                '/,?\s+S\.?\s*A\.?\s*DE\s*C\.?\s*V\.?$/u',
                '/,?\s+S\.?\s*DE\s*R\.?\s*L\.?\s*DE\s*C\.?\s*V\.?$/u',
                '/,?\s+S\.?\s*A\.?\s*P\.?\s*I\.?\s*DE\s*C\.?\s*V\.?$/u',
                '/,?\s+S\.?\s*C\.?$/u',
                '/,?\s+A\.?\s*C\.?$/u',
                '/,?\s+S\.?\s*A\.?$/u',
            ];
            $collapsed = preg_replace($patterns, '', $collapsed) ?? $collapsed;
        }

        return trim($collapsed, " \t\n\r\0\x0B,.");
    }

    public static function isValidUsoCfdiForRegimen(string $uso, string $regimen): bool
    {
        if (! isset(self::USOS_CFDI[$uso]) || ! isset(self::REGIMENES_FISCALES[$regimen])) {
            return false;
        }

        if ($regimen === '616') {
            return $uso === 'S01';
        }

        if ($regimen === '605') {
            return in_array($uso, ['S01', 'D10'], true);
        }

        return true;
    }

    /**
     * @return array<int, array{code: string, label: string, fisica: bool, moral: bool}>
     */
    public static function regimenesForFrontend(): array
    {
        $list = [];
        foreach (self::REGIMENES_FISCALES as $code => $meta) {
            $list[] = [
                'code' => (string) $code,
                'label' => "{$code} - {$meta['label']}",
                'fisica' => $meta['fisica'],
                'moral' => $meta['moral'],
            ];
        }

        return $list;
    }

    /**
     * @return array<int, array{code: string, label: string}>
     */
    public static function usosForFrontend(): array
    {
        $list = [];
        foreach (self::USOS_CFDI as $code => $label) {
            $list[] = [
                'code' => (string) $code,
                'label' => "{$code} - {$label}",
            ];
        }

        return $list;
    }

    /**
     * @return array<int, array{code: string, label: string}>
     */
    public static function formasPagoForFrontend(): array
    {
        $list = [];
        foreach (self::FORMAS_PAGO as $code => $label) {
            $list[] = [
                'code' => (string) $code,
                'label' => "{$code} - {$label}",
            ];
        }

        return $list;
    }
}
