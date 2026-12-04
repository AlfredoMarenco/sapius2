<?php

namespace App\Services;

use App\Models\ScheduledCourse;
use DomainException;
use Illuminate\Support\Facades\Schema;

class OpenPayInstallmentService
{
    public const SUPPORTED_MONTHS = [3, 6, 9, 12];

    public const MIN_AMOUNT_BY_MONTHS = [
        3 => 300.0,
        6 => 600.0,
        9 => 900.0,
        12 => 1200.0,
    ];

    public const MSI_ERROR_CODES = [3201, 3203, 3204, 3205];

    public function isGloballyEnabled(): bool
    {
        return filter_var(config('openpay.msi_enabled', true), FILTER_VALIDATE_BOOLEAN)
            && Schema::hasTable('scheduled_course_msi_configs');
    }

    /**
     * Normalize, filter, deduplicate, and sort supported MSI months.
     *
     * @return array<int, int>
     */
    public function normalizeMonths(mixed $months): array
    {
        if (! is_array($months)) {
            return [];
        }

        $normalized = [];
        foreach ($months as $month) {
            $intMonth = (int) $month;
            if (in_array($intMonth, self::SUPPORTED_MONTHS, true)) {
                $normalized[] = $intMonth;
            }
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }

    /**
     * Get normalized MSI configuration for a scheduled course cohort.
     */
    public function getCohortConfig(ScheduledCourse $scheduled): array
    {
        if (! Schema::hasTable('scheduled_course_msi_configs')) {
            return [
                'enabled' => false,
                'months' => [],
                'allow_with_coupons' => true,
            ];
        }

        if (! $scheduled->relationLoaded('msiConfig')) {
            $scheduled->load('msiConfig');
        }

        $config = $scheduled->msiConfig;

        if (! $config) {
            return [
                'enabled' => false,
                'months' => [],
                'allow_with_coupons' => true,
            ];
        }

        return [
            'enabled' => (bool) $config->enabled,
            'months' => $this->normalizeMonths($config->allowed_months ?? []),
            'allow_with_coupons' => (bool) $config->allow_with_coupons,
        ];
    }

    /**
     * Compute eligible MSI plans and UI flags for checkout.
     */
    public function getCheckoutOptions(ScheduledCourse $scheduled, float $finalPrice, bool $hasCoupon): array
    {
        $cohortConfig = $this->getCohortConfig($scheduled);
        $globallyEnabled = $this->isGloballyEnabled();
        $cohortMonths = $cohortConfig['months'];
        $enabled = $globallyEnabled && $cohortConfig['enabled'] && $cohortMonths !== [];
        $allowWithCoupons = $cohortConfig['allow_with_coupons'];

        if (! $enabled || $finalPrice <= 0) {
            return [
                'enabled' => false,
                'allowWithCoupons' => $allowWithCoupons,
                'disabledByCoupon' => false,
                'belowMinimumAmount' => false,
                'minimumRequiredAmount' => null,
                'plans' => [],
            ];
        }

        if ($hasCoupon && ! $allowWithCoupons) {
            return [
                'enabled' => true,
                'allowWithCoupons' => false,
                'disabledByCoupon' => true,
                'belowMinimumAmount' => false,
                'minimumRequiredAmount' => null,
                'plans' => [],
            ];
        }

        $plans = [];
        $minConfiguredAmount = null;

        foreach ($cohortMonths as $months) {
            $minAmount = self::MIN_AMOUNT_BY_MONTHS[$months] ?? 0.0;
            if ($minConfiguredAmount === null || $minAmount < $minConfiguredAmount) {
                $minConfiguredAmount = $minAmount;
            }

            if ($finalPrice >= $minAmount) {
                $plans[] = [
                    'months' => $months,
                    'monthlyAmount' => round($finalPrice / $months, 2),
                    'totalAmount' => round($finalPrice, 2),
                    'minAmount' => $minAmount,
                ];
            }
        }

        return [
            'enabled' => true,
            'allowWithCoupons' => $allowWithCoupons,
            'disabledByCoupon' => false,
            'belowMinimumAmount' => $plans === [],
            'minimumRequiredAmount' => $minConfiguredAmount,
            'plans' => $plans,
        ];
    }

    /**
     * Compute catalog badge metadata for a scheduled course.
     */
    public function getCatalogBadge(ScheduledCourse $scheduled): ?array
    {
        $price = round((float) $scheduled->precio, 2);
        $options = $this->getCheckoutOptions($scheduled, $price, false);

        if ($options['plans'] === []) {
            return null;
        }

        $months = array_column($options['plans'], 'months');
        $maxMonths = max($months);

        return [
            'enabled' => true,
            'maxMonths' => $maxMonths,
            'minMonthlyAmount' => round($price / $maxMonths, 2),
            'months' => $months,
        ];
    }

    /**
     * Validate requested installments server-side before creating an OpenPay charge.
     */
    public function validateRequestedInstallments(
        ScheduledCourse $scheduled,
        float $finalPrice,
        bool $hasCoupon,
        int $requestedMonths
    ): int {
        if ($requestedMonths <= 1) {
            return 1;
        }

        $options = $this->getCheckoutOptions($scheduled, $finalPrice, $hasCoupon);

        if ($options['disabledByCoupon']) {
            throw new DomainException('Los Meses Sin Intereses no son acumulables con cupones de descuento en este curso.');
        }

        if ($options['belowMinimumAmount']) {
            $min = number_format((float) ($options['minimumRequiredAmount'] ?? 300), 2);
            throw new DomainException("El monto final debe ser de al menos \${$min} MXN para pagar a Meses Sin Intereses.");
        }

        $eligibleMonths = array_column($options['plans'], 'months');
        if (! in_array($requestedMonths, $eligibleMonths, true)) {
            throw new DomainException('El plazo de Meses Sin Intereses seleccionado no está disponible para este curso o monto.');
        }

        return $requestedMonths;
    }

    /**
     * Map OpenPay payment method + installments to legacy inscripciones.tipo_pago.
     */
    public function toTipoPago(string $baseMethod, int $installments = 1): string
    {
        if ($baseMethod === 'card' && in_array($installments, self::SUPPORTED_MONTHS, true)) {
            return "tarjeta_{$installments}msi";
        }

        return match ($baseMethod) {
            'store' => 'tienda',
            'bank_account' => 'spei',
            'cupon' => 'cupon',
            default => 'tarjeta',
        };
    }

    /**
     * Parse inscripciones.tipo_pago into human-readable labels and MSI metadata.
     */
    public function parseTipoPago(?string $tipoPago): array
    {
        $raw = trim((string) ($tipoPago ?? ''));

        if (preg_match('/^tarjeta_(3|6|9|12)msi$/i', $raw, $matches)) {
            $months = (int) $matches[1];

            return [
                'installments' => $months,
                'is_msi' => true,
                'label' => "Tarjeta ({$months} MSI)",
                'short_label' => "{$months} MSI",
            ];
        }

        return match (strtolower($raw)) {
            'tarjeta' => [
                'installments' => 1,
                'is_msi' => false,
                'label' => 'Tarjeta (1 exhibición)',
                'short_label' => 'Tarjeta',
            ],
            'cupon' => [
                'installments' => 1,
                'is_msi' => false,
                'label' => 'Cupón 100%',
                'short_label' => 'Cupón',
            ],
            'tienda' => [
                'installments' => 1,
                'is_msi' => false,
                'label' => 'Tienda (OXXO)',
                'short_label' => 'Tienda',
            ],
            'spei' => [
                'installments' => 1,
                'is_msi' => false,
                'label' => 'Transferencia SPEI',
                'short_label' => 'SPEI',
            ],
            'administrativo' => [
                'installments' => 1,
                'is_msi' => false,
                'label' => 'Administrativo',
                'short_label' => 'Admin',
            ],
            default => [
                'installments' => 1,
                'is_msi' => false,
                'label' => $raw !== '' ? $raw : 'No especificado',
                'short_label' => $raw !== '' ? $raw : 'N/A',
            ],
        };
    }

    /**
     * Translate OpenPay MSI error codes into clear Spanish messages.
     */
    public function resolveOpenPayMsiError(?int $errorCode): ?array
    {
        return match ($errorCode) {
            3201 => [
                'message' => 'Por el momento los Meses Sin Intereses no están disponibles en la pasarela. Puedes completar tu inscripción pagando en una sola exhibición.',
                'suggest_single_payment' => true,
            ],
            3203 => [
                'message' => 'Tu tarjeta no participa en Meses Sin Intereses o es de débito (MSI aplica solo con tarjetas de crédito participantes). Puedes pagar en una sola exhibición o intentar con otra tarjeta de crédito.',
                'suggest_single_payment' => true,
            ],
            3204 => [
                'message' => 'El monto de la compra no alcanza el mínimo requerido por el banco para Meses Sin Intereses. Puedes pagar en una sola exhibición.',
                'suggest_single_payment' => true,
            ],
            3205 => [
                'message' => 'El plazo de Meses Sin Intereses seleccionado no está permitido por el banco emisor de tu tarjeta. Intenta con un plazo menor o en una sola exhibición.',
                'suggest_single_payment' => true,
            ],
            default => null,
        };
    }
}
