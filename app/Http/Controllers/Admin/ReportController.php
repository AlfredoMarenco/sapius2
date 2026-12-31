<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\Enrollment;
use Inertia\Inertia;
use Openpay\Data\Openpay;
use Openpay\Data\OpenpayApiAuthError;
use Openpay\Data\OpenpayApiRequestError;
use Openpay\Data\OpenpayApiTransactionError;

class ReportController extends Controller
{
    public function index()
    {
        $totalInscriptions = Enrollment::count();
        $acceptedInscriptions = Enrollment::where('aceptado', 'si')->count();
        $pendingInscriptions = Enrollment::where('aceptado', 'no')->count();

        return Inertia::render('Admin/Reports/Index', [
            'stats' => [
                'total' => $totalInscriptions,
                'accepted' => $acceptedInscriptions,
                'pending' => $pendingInscriptions,
            ],
        ]);
    }

    public function inscriptions()
    {
        $inscriptions = Enrollment::with(['user', 'scheduledCourse.course'])
            ->whereNotNull('referencia')
            ->where('referencia', '!=', '')
            ->where('referencia', '!=', 'null')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->through(function ($ins) {
                return [
                    'id' => $ins->id,
                    'user_name' => $ins->user ? $ins->user->name : 'Usuario Desconocido',
                    'user_email' => $ins->user ? $ins->user->email : '',
                    'course_title' => $ins->scheduledCourse && $ins->scheduledCourse->course ? $ins->scheduledCourse->course->title : 'Curso',
                    'reference' => $ins->referencia,
                    'status' => $ins->aceptado,
                    'payment_type' => $ins->tipo_pago,
                    'created_at' => $ins->created_at ? $ins->created_at->format('d/m/Y H:i') : null,
                ];
            });

        return Inertia::render('Admin/Reports/Inscriptions', [
            'inscriptions' => $inscriptions,
        ]);
    }

    public function showInscription($id)
    {
        $enrollment = Enrollment::with(['user', 'scheduledCourse.course'])->findOrFail($id);

        $discount = null;
        if ($enrollment->clave) {
            $normalizedKey = strtoupper(trim((string) $enrollment->clave));
            $discount = Discount::where('clave', $normalizedKey)
                ->where('curso_programado_id', $enrollment->curso_programado_id)
                ->first()
                ?? Discount::where('clave', $normalizedKey)->first();
        }

        $basePrice = round((float) ($enrollment->scheduledCourse?->precio ?? 0), 2);
        $discountPercent = $discount ? max(0.0, min(100.0, (float) $discount->descuento)) : 0.0;
        $estimatedAmount = round(max(0.0, $basePrice - ($basePrice * ($discountPercent / 100))), 2);

        $referencia = trim((string) ($enrollment->referencia ?? ''));
        $tipoPago = trim((string) ($enrollment->tipo_pago ?? ''));

        $charge = null;
        $openpayError = null;
        $openpayErrorHint = null;

        if ($this->isCouponEnrollment($referencia, $tipoPago)) {
            $charge = [
                'source' => 'coupon',
                'provider_label' => 'Cupón de Descuento',
                'status' => 'completed',
                'description' => 'Pago cubierto al 100% por cupón de descuento.',
                'method' => 'Cupón 100%',
                'amount' => 0.00,
                'currency' => 'MXN',
                'created_at' => $enrollment->created_at?->format('d/m/Y H:i'),
            ];
        } elseif ($this->isLegacyConektaReference($referencia)) {
            $charge = [
                'id' => $referencia,
                'source' => 'conekta_legacy',
                'provider_label' => 'Conekta (Histórico)',
                'status' => $enrollment->aceptado === 'si' ? 'completed' : 'pending',
                'description' => 'Transacción histórica procesada en la pasarela anterior (Conekta).',
                'method' => $tipoPago !== '' ? $tipoPago : 'Tarjeta',
                'amount' => $estimatedAmount,
                'is_estimated_amount' => true,
                'currency' => 'MXN',
                'created_at' => $enrollment->created_at?->format('d/m/Y H:i'),
            ];
        } elseif ($this->isAdministrativeOrNonGatewayEnrollment($referencia, $tipoPago)) {
            $isCourtesy = stripos($tipoPago, 'cortesia') !== false || stripos($referencia, 'demo') !== false;
            $hasReference = $referencia !== '' && strcasecmp($referencia, 'null') !== 0;

            $charge = [
                'id' => $hasReference ? $referencia : null,
                'source' => $isCourtesy ? 'courtesy' : 'administrative',
                'provider_label' => $isCourtesy ? 'Cortesía / Demo' : 'Registro Administrativo',
                'status' => $enrollment->aceptado === 'si' ? 'completed' : 'pending',
                'description' => $hasReference
                    ? $referencia
                    : 'Inscripción registrada directamente en plataforma sin cargo en pasarela.',
                'method' => $tipoPago !== '' ? $tipoPago : 'Administrativo',
                'amount' => $isCourtesy ? 0.00 : null,
                'currency' => 'MXN',
                'created_at' => $enrollment->created_at?->format('d/m/Y H:i'),
            ];
        } else {
            $merchantId = trim((string) config('openpay.merchant_id', ''));
            $privateKey = trim((string) config('openpay.private_key', ''));
            $sandbox = filter_var(config('openpay.sandbox', true), FILTER_VALIDATE_BOOLEAN);
            $country = (string) (config('openpay.country', 'MX') ?: 'MX');
            $ip = (string) (config('openpay.ip') ?: '127.0.0.1');

            if ($merchantId === '' || $privateKey === '') {
                $openpayError = 'Las credenciales de OpenPay no están configuradas en este entorno.';
                $openpayErrorHint = 'Configura OPENPAY_MERCHANT_ID y OPENPAY_PRIVATE_KEY en el archivo .env y limpia la caché de configuración.';
            } else {
                try {
                    Openpay::setProductionMode(! $sandbox);
                    $openpay = Openpay::getInstance($merchantId, $privateKey, $country, $ip);
                    $openpayCharge = $openpay->charges->get($referencia);

                    $charge = [
                        'id' => $openpayCharge->id ?? null,
                        'source' => 'openpay',
                        'provider_label' => 'OpenPay',
                        'status' => $openpayCharge->status ?? null,
                        'description' => $openpayCharge->description ?? null,
                        'method' => $openpayCharge->method ?? null,
                        'amount' => $openpayCharge->amount ?? null,
                        'currency' => $openpayCharge->currency ?? 'MXN',
                        'created_at' => $openpayCharge->creation_date ?? null,
                        'card' => isset($openpayCharge->card) && $openpayCharge->card ? [
                            'card_number' => $openpayCharge->card->card_number ?? null,
                            'brand' => $openpayCharge->card->brand ?? null,
                        ] : null,
                        'customer' => isset($openpayCharge->customer) && $openpayCharge->customer ? [
                            'name' => $openpayCharge->customer->name ?? null,
                            'email' => $openpayCharge->customer->email ?? null,
                        ] : null,
                        'error_message' => $openpayCharge->error_message ?? null,
                    ];
                } catch (OpenpayApiAuthError $e) {
                    \Log::warning('Error de autenticación consultando cargo en OpenPay desde ReportController', [
                        'enrollment_id' => $enrollment->id,
                        'sandbox' => $sandbox,
                        'code' => $e->getCode(),
                    ]);

                    $openpayError = 'OpenPay rechazó las credenciales configuradas.';
                    $openpayErrorHint = 'Verifica que OPENPAY_SANDBOX coincida con el tipo de llaves configuradas (sandbox vs producción).';
                } catch (OpenpayApiTransactionError|OpenpayApiRequestError $e) {
                    $safeMessage = $this->sanitizeOpenPayMessage($e->getMessage(), $privateKey);
                    \Log::warning('Error consultando cargo en OpenPay desde ReportController', [
                        'enrollment_id' => $enrollment->id,
                        'code' => $e->getCode(),
                        'error' => $safeMessage,
                    ]);

                    if ((int) $e->getCode() === 1005) {
                        $openpayError = "El cargo {$referencia} no fue encontrado en la cuenta de OpenPay configurada.";
                        $openpayErrorHint = 'Es posible que la transacción pertenezca a otro entorno (sandbox vs producción) o a una cuenta anterior.';
                    } else {
                        $openpayError = 'No fue posible consultar el detalle del cargo en OpenPay en este momento.';
                    }
                } catch (\Throwable $e) {
                    $safeMessage = $this->sanitizeOpenPayMessage($e->getMessage(), $privateKey);

                    \Log::warning('Error consultando cargo en OpenPay desde ReportController', [
                        'enrollment_id' => $enrollment->id,
                        'error' => $safeMessage,
                    ]);

                    $openpayError = 'No fue posible consultar el detalle del cargo en OpenPay en este momento.';
                }
            }
        }

        return Inertia::render('Admin/Reports/ShowEnrollment', [
            'enrollment' => $enrollment,
            'discount' => $discount,
            'charge' => $charge,
            'openpayError' => $openpayError,
            'openpayErrorHint' => $openpayErrorHint,
        ]);
    }

    private function isCouponEnrollment(string $referencia, string $tipoPago): bool
    {
        if (strcasecmp($referencia, 'Cupon de descuento') === 0) {
            return true;
        }

        if ($this->isValidOpenPayChargeId($referencia)) {
            return false;
        }

        return strtolower($tipoPago) === 'cupon' || stripos($tipoPago, 'cupon') !== false;
    }

    private function isLegacyConektaReference(string $referencia): bool
    {
        return str_starts_with(strtolower($referencia), 'ord_');
    }

    private function isAdministrativeOrNonGatewayEnrollment(string $referencia, string $tipoPago): bool
    {
        if ($referencia === '' || strcasecmp($referencia, 'null') === 0) {
            return true;
        }

        if (
            strtolower($tipoPago) === 'administrativo'
            || stripos($tipoPago, 'cortesia') !== false
            || stripos($referencia, 'administrador') !== false
            || stripos($referencia, 'manual') !== false
            || stripos($referencia, 'demo') !== false
        ) {
            return true;
        }

        return ! $this->isValidOpenPayChargeId($referencia);
    }

    private function isValidOpenPayChargeId(string $referencia): bool
    {
        return preg_match('/^[a-z][a-z0-9]{14,20}$/i', $referencia) === 1;
    }

    private function sanitizeOpenPayMessage(string $message, string $privateKey): string
    {
        if ($privateKey !== '') {
            $message = str_replace($privateKey, '[REDACTED]', $message);
        }

        return (string) preg_replace('/sk_[a-zA-Z0-9_]+/', '[REDACTED]', $message);
    }
}
