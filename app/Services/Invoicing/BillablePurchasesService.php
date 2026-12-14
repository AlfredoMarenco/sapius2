<?php

namespace App\Services\Invoicing;

use App\Models\Discount;
use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\SatInvoice;
use App\Models\SatInvoiceItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class BillablePurchasesService
{
    /**
     * Get all paid purchases for a student (courses, guides, simulators, and reshipments).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getStudentPurchases(User $student): array
    {
        $items = [];
        $nowMx = Carbon::now('America/Mexico_City');
        $sameMonthOnly = (bool) config('invoicing.student_same_month_only', true);

        $invoicedMap = $this->getActiveInvoicedSourceMap();

        if (Schema::hasTable('inscripciones')) {
            $enrollments = Enrollment::query()
                ->with(['scheduledCourse.course.category', 'scheduledCourse.category'])
                ->where('user_id', $student->id)
                ->where('aceptado', 'si')
                ->orderByDesc('id')
                ->get();

            $discountMap = $this->loadDiscountsMap($enrollments);

            foreach ($enrollments as $enrollment) {
                $computed = $this->buildEnrollmentPurchase($enrollment, $discountMap, $invoicedMap, $nowMx, $sameMonthOnly);
                if ($computed !== null) {
                    $items[] = $computed;
                }
            }
        }

        if (Schema::hasTable('material_shipments')) {
            $shipments = MaterialShipment::query()
                ->with(['scheduledCourse.course'])
                ->where('user_id', $student->id)
                ->whereNotNull('reship_paid_at')
                ->where('reship_charge_amount', '>', 0)
                ->orderByDesc('id')
                ->get();

            foreach ($shipments as $shipment) {
                $computed = $this->buildShipmentPurchase($shipment, $invoicedMap, $nowMx, $sameMonthOnly);
                if ($computed !== null) {
                    $items[] = $computed;
                }
            }
        }

        usort($items, fn (array $a, array $b) => strcmp((string) $b['purchased_at_iso'], (string) $a['purchased_at_iso']));

        return $items;
    }

    /**
     * Find a specific billable purchase for a student.
     *
     * @return array<string, mixed>|null
     */
    public function findStudentPurchase(User $student, string $sourceType, int $sourceId): ?array
    {
        foreach ($this->getStudentPurchases($student) as $purchase) {
            if ($purchase['source_type'] === $sourceType && (int) $purchase['source_id'] === $sourceId) {
                return $purchase;
            }
        }

        return null;
    }

    /**
     * Get all un-invoiced paid purchases for a specific month/year (for Factura Global).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getUninvoicedPurchasesForMonth(int $year, int $month): array
    {
        $invoicedMap = $this->getActiveInvoicedSourceMap();
        $results = [];

        $start = Carbon::create($year, $month, 1, 0, 0, 0, 'America/Mexico_City')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        if (Schema::hasTable('inscripciones')) {
            $enrollments = Enrollment::query()
                ->with(['user', 'scheduledCourse.course.category', 'scheduledCourse.category'])
                ->where('aceptado', 'si')
                ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])
                ->orderBy('id')
                ->get();

            $discountMap = $this->loadDiscountsMap($enrollments);

            foreach ($enrollments as $enrollment) {
                $key = 'enrollment:'.$enrollment->id;
                if (isset($invoicedMap[$key])) {
                    continue;
                }

                $computed = $this->buildEnrollmentPurchase($enrollment, $discountMap, $invoicedMap, $start, false);
                if ($computed !== null && $computed['amount'] > 0) {
                    $computed['student_name'] = $enrollment->user?->name ?? 'Alumno';
                    $results[] = $computed;
                }
            }
        }

        if (Schema::hasTable('material_shipments')) {
            $shipments = MaterialShipment::query()
                ->with(['user', 'scheduledCourse.course'])
                ->whereNotNull('reship_paid_at')
                ->where('reship_charge_amount', '>', 0)
                ->whereBetween('reship_paid_at', [$start->copy()->utc(), $end->copy()->utc()])
                ->orderBy('id')
                ->get();

            foreach ($shipments as $shipment) {
                $key = 'material_shipment:'.$shipment->id;
                if (isset($invoicedMap[$key])) {
                    continue;
                }

                $computed = $this->buildShipmentPurchase($shipment, $invoicedMap, $start, false);
                if ($computed !== null && $computed['amount'] > 0) {
                    $computed['student_name'] = $shipment->user?->name ?? 'Alumno';
                    $results[] = $computed;
                }
            }
        }

        return $results;
    }

    /**
     * @return array<string, array{invoice_id: int, uuid: ?string, invoice_scope: string}>
     */
    protected function getActiveInvoicedSourceMap(): array
    {
        if (! Schema::hasTable('sat_invoice_items') || ! Schema::hasTable('sat_invoices')) {
            return [];
        }

        $rows = SatInvoiceItem::query()
            ->join('sat_invoices', 'sat_invoices.id', '=', 'sat_invoice_items.sat_invoice_id')
            ->where('sat_invoices.status', '!=', SatInvoice::STATUS_CANCELED)
            ->whereNotNull('sat_invoice_items.source_type')
            ->whereNotNull('sat_invoice_items.source_id')
            ->select([
                'sat_invoice_items.source_type',
                'sat_invoice_items.source_id',
                'sat_invoices.id as invoice_id',
                'sat_invoices.uuid',
                'sat_invoices.invoice_scope',
            ])
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map["{$row->source_type}:{$row->source_id}"] = [
                'invoice_id' => (int) $row->invoice_id,
                'uuid' => $row->uuid,
                'invoice_scope' => (string) $row->invoice_scope,
            ];
        }

        return $map;
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, float>
     */
    protected function loadDiscountsMap(Collection $enrollments): array
    {
        if (! Schema::hasTable('descuentos')) {
            return [];
        }

        $codes = $enrollments->pluck('clave')->filter()->map(fn ($c) => strtoupper(trim((string) $c)))->unique()->values()->all();
        if ($codes === []) {
            return [];
        }

        $map = [];
        foreach (Discount::whereIn('clave', $codes)->get() as $discount) {
            $map[strtoupper(trim((string) $discount->clave)).':'.$discount->curso_programado_id] = (float) $discount->descuento;
        }

        return $map;
    }

    /**
     * @param  array<string, float>  $discountMap
     * @param  array<string, array{invoice_id: int, uuid: ?string, invoice_scope: string}>  $invoicedMap
     * @return array<string, mixed>|null
     */
    protected function buildEnrollmentPurchase(
        Enrollment $enrollment,
        array $discountMap,
        array $invoicedMap,
        Carbon $nowMx,
        bool $sameMonthOnly
    ): ?array {
        $ref = trim((string) ($enrollment->referencia ?? ''));
        if ($ref === '' || strcasecmp($ref, 'Cupon de descuento') === 0 || strcasecmp($ref, 'null') === 0) {
            return null;
        }

        $cohort = $enrollment->scheduledCourse;
        if (! $cohort) {
            return null;
        }

        $basePrice = round((float) ($cohort->precio ?? 0), 2);
        if ($basePrice <= 0) {
            return null;
        }

        $couponKey = strtoupper(trim((string) ($enrollment->clave ?? ''))).':'.$cohort->id;
        $discountPercent = $discountMap[$couponKey] ?? 0.0;
        $discountPercent = max(0.0, min(100.0, $discountPercent));
        $finalAmount = round(max(0.0, $basePrice - ($basePrice * ($discountPercent / 100))), 2);

        if ($finalAmount <= 0) {
            return null;
        }

        $categoryName = $cohort->category?->name ?? $cohort->course?->category?->name ?? 'Curso';
        $courseTitle = $cohort->course?->title ?? 'Programa Académico Sapius';
        $cohortCode = $cohort->identificador ? " ({$cohort->identificador})" : '';

        $purchasedAt = $enrollment->created_at
            ? Carbon::parse($enrollment->created_at)->setTimezone('America/Mexico_City')
            : $nowMx->copy();

        $invoiced = $invoicedMap['enrollment:'.$enrollment->id] ?? null;
        $isSameMonth = $purchasedAt->year === $nowMx->year && $purchasedAt->month === $nowMx->month;
        $canStudentInvoice = $invoiced === null && (! $sameMonthOnly || $isSameMonth);

        return [
            'source_type' => 'enrollment',
            'source_id' => (int) $enrollment->id,
            'category' => $categoryName,
            'title' => $courseTitle,
            'description' => "{$categoryName}: {$courseTitle}{$cohortCode} — Ref: {$ref}",
            'reference' => $ref,
            'payment_type' => (string) ($enrollment->tipo_pago ?? 'tarjeta'),
            'amount' => $finalAmount,
            'product_key' => (string) config('invoicing.defaults.product_key', '86101700'),
            'purchased_at' => $purchasedAt->format('d/m/Y H:i'),
            'purchased_at_iso' => $purchasedAt->toIso8601String(),
            'is_same_month' => $isSameMonth,
            'invoiced' => $invoiced !== null,
            'invoice_id' => $invoiced['invoice_id'] ?? null,
            'invoice_uuid' => $invoiced['uuid'] ?? null,
            'invoice_scope' => $invoiced['invoice_scope'] ?? null,
            'can_student_invoice' => $canStudentInvoice,
        ];
    }

    /**
     * @param  array<string, array{invoice_id: int, uuid: ?string, invoice_scope: string}>  $invoicedMap
     * @return array<string, mixed>|null
     */
    protected function buildShipmentPurchase(
        MaterialShipment $shipment,
        array $invoicedMap,
        Carbon $nowMx,
        bool $sameMonthOnly
    ): ?array {
        $amount = round((float) ($shipment->reship_charge_amount ?? 0), 2);
        if ($amount <= 0 || ! $shipment->reship_paid_at) {
            return null;
        }

        $purchasedAt = Carbon::parse($shipment->reship_paid_at)->setTimezone('America/Mexico_City');
        $courseTitle = $shipment->scheduledCourse?->course?->title ?? 'Material Didáctico Sapius';
        $ref = (string) ($shipment->reship_payment_reference ?: 'ENVIO-'.$shipment->id);

        $invoiced = $invoicedMap['material_shipment:'.$shipment->id] ?? null;
        $isSameMonth = $purchasedAt->year === $nowMx->year && $purchasedAt->month === $nowMx->month;
        $canStudentInvoice = $invoiced === null && (! $sameMonthOnly || $isSameMonth);

        return [
            'source_type' => 'material_shipment',
            'source_id' => (int) $shipment->id,
            'category' => 'Envío de Material',
            'title' => "Reenvío / Envío de material — {$courseTitle}",
            'description' => "Servicio de envío de material didáctico ({$courseTitle}) — Ref: {$ref}",
            'reference' => $ref,
            'payment_type' => 'tarjeta',
            'amount' => $amount,
            'product_key' => (string) config('invoicing.defaults.shipping_product_key', '78102200'),
            'purchased_at' => $purchasedAt->format('d/m/Y H:i'),
            'purchased_at_iso' => $purchasedAt->toIso8601String(),
            'is_same_month' => $isSameMonth,
            'invoiced' => $invoiced !== null,
            'invoice_id' => $invoiced['invoice_id'] ?? null,
            'invoice_uuid' => $invoiced['uuid'] ?? null,
            'invoice_scope' => $invoiced['invoice_scope'] ?? null,
            'can_student_invoice' => $canStudentInvoice,
        ];
    }
}
