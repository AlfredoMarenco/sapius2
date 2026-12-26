<?php

namespace App\Services\Invoicing;

use App\Models\SatInvoice;
use App\Models\SatInvoiceItem;
use App\Models\User;
use App\Models\UserFiscalProfile;
use App\Support\SatCatalogs;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SatInvoicingManager
{
    public function __construct(
        protected FacturapiService $facturapi,
        protected BillablePurchasesService $purchases,
    ) {}

    /**
     * @param  array{cfdi_use?: string, payment_form?: string, email?: string}  $overrides
     */
    public function stampPurchaseForUser(
        User $student,
        string $sourceType,
        int $sourceId,
        array $overrides = [],
        ?User $actor = null,
        bool $bypassMonthWindow = false
    ): SatInvoice {
        $profile = UserFiscalProfile::where('user_id', $student->id)->first();
        if (! $profile) {
            throw new RuntimeException('El alumno no tiene un Perfil Fiscal SAT guardado. Completa los datos fiscales primero.');
        }

        return Cache::lock("sat_stamp:{$sourceType}:{$sourceId}", 30)->block(5, function () use (
            $student,
            $sourceType,
            $sourceId,
            $overrides,
            $actor,
            $bypassMonthWindow,
            $profile
        ): SatInvoice {
            $purchase = $this->purchases->findStudentPurchase($student, $sourceType, $sourceId);
            if (! $purchase) {
                throw new RuntimeException('No se encontró una compra pagada elegible para facturar.');
            }

            if ($purchase['invoiced']) {
                throw new RuntimeException('Esta compra ya cuenta con una factura vigente.');
            }

            if (! $bypassMonthWindow && ! $purchase['can_student_invoice']) {
                throw new RuntimeException('El periodo de autofacturación (mes calendario de la compra) ha cerrado. Solicita apoyo en Soporte o con Administración.');
            }

            $cfdiUse = (string) ($overrides['cfdi_use'] ?? $profile->default_cfdi_use ?? 'G03');
            $paymentForm = (string) ($overrides['payment_form'] ?? $profile->default_payment_form ?? '04');

            if (! SatCatalogs::isValidUsoCfdiForRegimen($cfdiUse, $profile->tax_regime)) {
                throw new RuntimeException("El Uso de CFDI ({$cfdiUse}) no es compatible con el Régimen Fiscal ({$profile->tax_regime}).");
            }

            $taxMode = (string) config('invoicing.defaults.tax_mode', 'iva_16');
            $total = (float) $purchase['amount'];
            [$subtotal, $taxAmount] = $this->calculateTaxBreakdown($total, $taxMode, true);

            $payload = [
                'type' => 'I',
                'customer' => [
                    'legal_name' => $profile->legal_name,
                    'tax_id' => $profile->rfc,
                    'tax_system' => $profile->tax_regime,
                    'email' => $overrides['email'] ?? $profile->billing_email ?: $student->email,
                    'address' => [
                        'zip' => $profile->postal_code,
                    ],
                ],
                'payment_form' => $paymentForm,
                'payment_method' => 'PUE',
                'use' => $cfdiUse,
                'currency' => 'MXN',
                'items' => [
                    [
                        'quantity' => 1,
                        'product' => $this->buildFacturapiProduct(
                            $purchase['description'],
                            $purchase['product_key'],
                            $total,
                            $taxMode,
                            true
                        ),
                    ],
                ],
            ];

            $response = $this->facturapi->createInvoice($payload);

            return DB::transaction(function () use (
                $student,
                $actor,
                $profile,
                $purchase,
                $cfdiUse,
                $paymentForm,
                $subtotal,
                $taxAmount,
                $total,
                $taxMode,
                $response
            ): SatInvoice {
                $invoice = SatInvoice::create([
                    'user_id' => $student->id,
                    'issued_by_user_id' => $actor?->id ?? $student->id,
                    'invoice_scope' => SatInvoice::SCOPE_INDIVIDUAL,
                    'source_type' => $purchase['source_type'],
                    'source_id' => $purchase['source_id'],
                    'provider' => 'facturapi',
                    'is_live' => $this->facturapi->isLiveMode(),
                    'facturapi_invoice_id' => $response['id'] ?? null,
                    'uuid' => $response['uuid'] ?? null,
                    'series' => $response['series'] ?? null,
                    'folio_number' => isset($response['folio_number']) ? (string) $response['folio_number'] : null,
                    'status' => $response['status'] ?? SatInvoice::STATUS_VALID,
                    'receiver_rfc' => $profile->rfc,
                    'receiver_legal_name' => $profile->legal_name,
                    'receiver_tax_regime' => $profile->tax_regime,
                    'receiver_postal_code' => $profile->postal_code,
                    'cfdi_use' => $cfdiUse,
                    'payment_form' => $paymentForm,
                    'payment_method' => 'PUE',
                    'currency' => 'MXN',
                    'subtotal' => $subtotal,
                    'tax_amount' => $taxAmount,
                    'total' => $total,
                    'tax_mode' => $taxMode,
                    'concept_description' => $purchase['description'],
                    'product_key' => $purchase['product_key'],
                    'raw_response' => $response,
                    'stamped_at' => now(),
                ]);

                SatInvoiceItem::create([
                    'sat_invoice_id' => $invoice->id,
                    'source_type' => $purchase['source_type'],
                    'source_id' => $purchase['source_id'],
                    'description' => $purchase['description'],
                    'product_key' => $purchase['product_key'],
                    'unit_key' => (string) config('invoicing.defaults.unit_key', 'E48'),
                    'quantity' => 1,
                    'unit_price' => $total,
                    'total_amount' => $total,
                    'tax_mode' => $taxMode,
                ]);

                return $invoice;
            });
        });
    }

    /**
     * @param  array{description: string, amount: float, product_key?: string, tax_mode?: string, cfdi_use?: string, payment_form?: string}  $manualData
     */
    public function stampManualInvoice(User $student, array $manualData, User $adminActor): SatInvoice
    {
        $profile = UserFiscalProfile::where('user_id', $student->id)->first();
        if (! $profile) {
            throw new RuntimeException('El alumno no tiene un Perfil Fiscal SAT guardado.');
        }

        $cfdiUse = (string) ($manualData['cfdi_use'] ?? $profile->default_cfdi_use ?? 'G03');
        $paymentForm = (string) ($manualData['payment_form'] ?? $profile->default_payment_form ?? '04');
        $taxMode = (string) ($manualData['tax_mode'] ?? config('invoicing.defaults.tax_mode', 'iva_16'));
        $productKey = (string) ($manualData['product_key'] ?? config('invoicing.defaults.product_key', '86101700'));
        $description = trim((string) $manualData['description']);
        $total = round((float) $manualData['amount'], 2);

        if ($total <= 0) {
            throw new RuntimeException('El importe debe ser mayor a cero.');
        }

        if (! SatCatalogs::isValidUsoCfdiForRegimen($cfdiUse, $profile->tax_regime)) {
            throw new RuntimeException("El Uso de CFDI ({$cfdiUse}) no es compatible con el Régimen Fiscal ({$profile->tax_regime}).");
        }

        [$subtotal, $taxAmount] = $this->calculateTaxBreakdown($total, $taxMode, true);

        $payload = [
            'type' => 'I',
            'customer' => [
                'legal_name' => $profile->legal_name,
                'tax_id' => $profile->rfc,
                'tax_system' => $profile->tax_regime,
                'email' => $profile->billing_email ?: $student->email,
                'address' => [
                    'zip' => $profile->postal_code,
                ],
            ],
            'payment_form' => $paymentForm,
            'payment_method' => 'PUE',
            'use' => $cfdiUse,
            'currency' => 'MXN',
            'items' => [
                [
                    'quantity' => 1,
                    'product' => $this->buildFacturapiProduct($description, $productKey, $total, $taxMode, true),
                ],
            ],
        ];

        $response = $this->facturapi->createInvoice($payload);

        return DB::transaction(function () use (
            $student,
            $adminActor,
            $profile,
            $cfdiUse,
            $paymentForm,
            $subtotal,
            $taxAmount,
            $total,
            $taxMode,
            $description,
            $productKey,
            $response
        ): SatInvoice {
            $invoice = SatInvoice::create([
                'user_id' => $student->id,
                'issued_by_user_id' => $adminActor->id,
                'invoice_scope' => SatInvoice::SCOPE_MANUAL,
                'source_type' => 'manual',
                'source_id' => null,
                'provider' => 'facturapi',
                'is_live' => $this->facturapi->isLiveMode(),
                'facturapi_invoice_id' => $response['id'] ?? null,
                'uuid' => $response['uuid'] ?? null,
                'series' => $response['series'] ?? null,
                'folio_number' => isset($response['folio_number']) ? (string) $response['folio_number'] : null,
                'status' => $response['status'] ?? SatInvoice::STATUS_VALID,
                'receiver_rfc' => $profile->rfc,
                'receiver_legal_name' => $profile->legal_name,
                'receiver_tax_regime' => $profile->tax_regime,
                'receiver_postal_code' => $profile->postal_code,
                'cfdi_use' => $cfdiUse,
                'payment_form' => $paymentForm,
                'payment_method' => 'PUE',
                'currency' => 'MXN',
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'tax_mode' => $taxMode,
                'concept_description' => $description,
                'product_key' => $productKey,
                'raw_response' => $response,
                'stamped_at' => now(),
            ]);

            SatInvoiceItem::create([
                'sat_invoice_id' => $invoice->id,
                'source_type' => 'manual',
                'source_id' => null,
                'description' => $description,
                'product_key' => $productKey,
                'unit_key' => (string) config('invoicing.defaults.unit_key', 'E48'),
                'quantity' => 1,
                'unit_price' => $total,
                'total_amount' => $total,
                'tax_mode' => $taxMode,
            ]);

            return $invoice;
        });
    }

    public function stampGlobalInvoice(int $year, int $month, string $paymentForm, User $adminActor): SatInvoice
    {
        $pending = $this->purchases->getUninvoicedPurchasesForMonth($year, $month);
        if ($pending === []) {
            throw new RuntimeException('No hay compras pagadas pendientes de facturar en el mes seleccionado.');
        }

        $taxMode = (string) config('invoicing.defaults.tax_mode', 'iva_16');
        $monthStr = str_pad((string) $month, 2, '0', STR_PAD_LEFT);

        $itemsPayload = [];
        $totalSum = 0.0;
        foreach ($pending as $purchase) {
            $amount = (float) $purchase['amount'];
            $totalSum += $amount;
            $itemsPayload[] = [
                'quantity' => 1,
                'product' => $this->buildFacturapiProduct(
                    $purchase['description'],
                    $purchase['product_key'],
                    $amount,
                    $taxMode,
                    true
                ),
            ];
        }

        $totalSum = round($totalSum, 2);
        [$subtotal, $taxAmount] = $this->calculateTaxBreakdown($totalSum, $taxMode, true);

        $payload = [
            'type' => 'I',
            'customer' => [
                'legal_name' => 'PUBLICO EN GENERAL',
                'tax_id' => 'XAXX010101000',
                'tax_system' => '616',
            ],
            'payment_form' => $paymentForm,
            'payment_method' => 'PUE',
            'use' => 'S01',
            'currency' => 'MXN',
            'global' => [
                'periodicity' => 'month',
                'months' => $monthStr,
                'year' => $year,
            ],
            'items' => $itemsPayload,
        ];

        $response = $this->facturapi->createInvoice($payload);

        return DB::transaction(function () use (
            $adminActor,
            $pending,
            $paymentForm,
            $subtotal,
            $taxAmount,
            $totalSum,
            $taxMode,
            $monthStr,
            $year,
            $response
        ): SatInvoice {
            $count = count($pending);
            $description = "Factura Global {$monthStr}/{$year} — {$count} operaciones al público en general";

            $invoice = SatInvoice::create([
                'user_id' => null,
                'issued_by_user_id' => $adminActor->id,
                'invoice_scope' => SatInvoice::SCOPE_GLOBAL,
                'source_type' => 'global_batch',
                'source_id' => null,
                'provider' => 'facturapi',
                'is_live' => $this->facturapi->isLiveMode(),
                'facturapi_invoice_id' => $response['id'] ?? null,
                'uuid' => $response['uuid'] ?? null,
                'series' => $response['series'] ?? null,
                'folio_number' => isset($response['folio_number']) ? (string) $response['folio_number'] : null,
                'status' => $response['status'] ?? SatInvoice::STATUS_VALID,
                'receiver_rfc' => 'XAXX010101000',
                'receiver_legal_name' => 'PUBLICO EN GENERAL',
                'receiver_tax_regime' => '616',
                'receiver_postal_code' => '00000',
                'cfdi_use' => 'S01',
                'payment_form' => $paymentForm,
                'payment_method' => 'PUE',
                'currency' => 'MXN',
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total' => $totalSum,
                'tax_mode' => $taxMode,
                'concept_description' => $description,
                'product_key' => (string) config('invoicing.defaults.product_key', '86101700'),
                'global_periodicity' => 'month',
                'global_month' => $monthStr,
                'global_year' => $year,
                'raw_response' => $response,
                'stamped_at' => now(),
            ]);

            foreach ($pending as $purchase) {
                SatInvoiceItem::create([
                    'sat_invoice_id' => $invoice->id,
                    'source_type' => $purchase['source_type'],
                    'source_id' => $purchase['source_id'],
                    'description' => $purchase['description'],
                    'product_key' => $purchase['product_key'],
                    'unit_key' => (string) config('invoicing.defaults.unit_key', 'E48'),
                    'quantity' => 1,
                    'unit_price' => (float) $purchase['amount'],
                    'total_amount' => (float) $purchase['amount'],
                    'tax_mode' => $taxMode,
                ]);
            }

            return $invoice;
        });
    }

    public function cancelInvoice(SatInvoice $invoice, string $motive, ?string $substitutionUuid, User $adminActor): SatInvoice
    {
        if ($invoice->status === SatInvoice::STATUS_CANCELED) {
            throw new RuntimeException('Esta factura ya se encuentra cancelada.');
        }

        if (! $invoice->facturapi_invoice_id) {
            throw new RuntimeException('La factura no tiene un identificador de Facturapi asociado.');
        }

        if ($motive === '01' && trim((string) $substitutionUuid) === '') {
            throw new RuntimeException('El motivo 01 requiere el UUID o ID de la factura que sustituye a esta.');
        }

        $response = $this->facturapi->cancelInvoice(
            $invoice->facturapi_invoice_id,
            $motive,
            $substitutionUuid ? trim($substitutionUuid) : null
        );

        $invoice->update([
            'status' => SatInvoice::STATUS_CANCELED,
            'cancellation_status' => $response['cancellation_status'] ?? 'accepted',
            'cancellation_motive' => $motive,
            'substitution_uuid' => $substitutionUuid ? trim($substitutionUuid) : null,
            'canceled_at' => now(),
        ]);

        return $invoice->fresh();
    }

    public function getOrFetchPdf(SatInvoice $invoice): string
    {
        if ($invoice->pdf_local_path && Storage::disk('local')->exists($invoice->pdf_local_path)) {
            return (string) Storage::disk('local')->get($invoice->pdf_local_path);
        }

        if (! $invoice->facturapi_invoice_id) {
            throw new RuntimeException('La factura no tiene PDF disponible.');
        }

        $binary = $this->facturapi->downloadPdf($invoice->facturapi_invoice_id);
        $path = $this->buildLocalPath($invoice, 'pdf');
        Storage::disk('local')->put($path, $binary);
        $invoice->update(['pdf_local_path' => $path]);

        return $binary;
    }

    public function getOrFetchXml(SatInvoice $invoice): string
    {
        if ($invoice->xml_local_path && Storage::disk('local')->exists($invoice->xml_local_path)) {
            return (string) Storage::disk('local')->get($invoice->xml_local_path);
        }

        if (! $invoice->facturapi_invoice_id) {
            throw new RuntimeException('La factura no tiene XML disponible.');
        }

        $binary = $this->facturapi->downloadXml($invoice->facturapi_invoice_id);
        $path = $this->buildLocalPath($invoice, 'xml');
        Storage::disk('local')->put($path, $binary);
        $invoice->update(['xml_local_path' => $path]);

        return $binary;
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildFacturapiProduct(
        string $description,
        string $productKey,
        float $price,
        string $taxMode,
        bool $taxIncluded
    ): array {
        $product = [
            'description' => mb_substr($description, 0, 500, 'UTF-8'),
            'product_key' => $productKey,
            'unit_key' => (string) config('invoicing.defaults.unit_key', 'E48'),
            'unit_name' => (string) config('invoicing.defaults.unit_name', 'Servicio'),
            'price' => round($price, 2),
            'tax_included' => $taxIncluded,
        ];

        if ($taxMode === 'iva_16') {
            $product['taxes'] = [['type' => 'IVA', 'rate' => 0.16]];
        } elseif ($taxMode === 'iva_0') {
            $product['taxes'] = [['type' => 'IVA', 'rate' => 0.0]];
        } elseif ($taxMode === 'exempt') {
            $product['taxability'] = '01';
            $product['taxes'] = [];
        }

        return $product;
    }

    /**
     * @return array{0: float, 1: float}
     */
    protected function calculateTaxBreakdown(float $total, string $taxMode, bool $taxIncluded): array
    {
        if ($taxMode !== 'iva_16') {
            return [round($total, 2), 0.0];
        }

        if ($taxIncluded) {
            $subtotal = round($total / 1.16, 2);
            $tax = round($total - $subtotal, 2);

            return [$subtotal, $tax];
        }

        $tax = round($total * 0.16, 2);

        return [round($total, 2), $tax];
    }

    protected function buildLocalPath(SatInvoice $invoice, string $ext): string
    {
        $date = $invoice->stamped_at ?: now();
        $name = $invoice->uuid ?: ($invoice->facturapi_invoice_id ?: 'cfdi-'.$invoice->id);

        return "fiscal/cfdis/{$date->format('Y')}/{$date->format('m')}/{$name}.{$ext}";
    }
}
