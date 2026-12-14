<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SatInvoice;
use App\Models\User;
use App\Models\UserFiscalProfile;
use App\Services\Invoicing\BillablePurchasesService;
use App\Services\Invoicing\FacturapiService;
use App\Services\Invoicing\SatInvoicingManager;
use App\Support\SatCatalogs;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

class SatInvoiceController extends Controller
{
    public function index(Request $request, BillablePurchasesService $purchasesService, FacturapiService $facturapi)
    {
        $nowMx = Carbon::now('America/Mexico_City');
        $targetYear = (int) ($request->input('year') ?: $nowMx->year);
        $targetMonth = (int) ($request->input('month') ?: $nowMx->month);

        $query = SatInvoice::with('user')->orderByDesc('id');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('receiver_rfc', 'like', "%{$search}%")
                    ->orWhere('receiver_legal_name', 'like', "%{$search}%")
                    ->orWhere('uuid', 'like', "%{$search}%")
                    ->orWhere('concept_description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status') && in_array($request->input('status'), [SatInvoice::STATUS_VALID, SatInvoice::STATUS_CANCELED], true)) {
            $query->where('status', $request->input('status'));
        }

        $invoices = $query->paginate(20)->withQueryString()->through(fn (SatInvoice $inv) => [
            'id' => $inv->id,
            'user_id' => $inv->user_id,
            'student_name' => $inv->user?->name ?? ($inv->invoice_scope === SatInvoice::SCOPE_GLOBAL ? 'Público en General' : 'N/A'),
            'invoice_scope' => $inv->invoice_scope,
            'uuid' => $inv->uuid,
            'series' => $inv->series,
            'folio_number' => $inv->folio_number,
            'status' => $inv->status,
            'cancellation_motive' => $inv->cancellation_motive,
            'receiver_rfc' => $inv->receiver_rfc,
            'receiver_legal_name' => $inv->receiver_legal_name,
            'cfdi_use' => $inv->cfdi_use,
            'payment_form' => $inv->payment_form,
            'subtotal' => $inv->subtotal,
            'tax_amount' => $inv->tax_amount,
            'total' => $inv->total,
            'concept_description' => $inv->concept_description,
            'stamped_at' => $inv->stamped_at?->format('d/m/Y H:i'),
            'is_live' => $inv->is_live,
        ]);

        $pendingGlobal = $purchasesService->getUninvoicedPurchasesForMonth($targetYear, $targetMonth);
        $pendingGlobalTotal = round(array_sum(array_column($pendingGlobal, 'amount')), 2);

        $monthStart = Carbon::create($nowMx->year, $nowMx->month, 1, 0, 0, 0, 'America/Mexico_City')->startOfMonth()->utc();
        $monthValidQuery = SatInvoice::where('status', SatInvoice::STATUS_VALID)->where('stamped_at', '>=', $monthStart);

        $studentsWithFiscal = UserFiscalProfile::with('user')
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->filter(fn (UserFiscalProfile $p) => $p->user !== null)
            ->map(fn (UserFiscalProfile $p) => [
                'user_id' => $p->user_id,
                'name' => $p->user->name,
                'email' => $p->user->email,
                'rfc' => $p->rfc,
                'legal_name' => $p->legal_name,
                'tax_regime' => $p->tax_regime,
                'default_cfdi_use' => $p->default_cfdi_use,
                'default_payment_form' => $p->default_payment_form,
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/Billing/Index', [
            'invoices' => $invoices,
            'filters' => $request->only(['search', 'status']),
            'stats' => [
                'month_count' => (clone $monthValidQuery)->count(),
                'month_total' => round((float) (clone $monthValidQuery)->sum('total'), 2),
                'pending_global_count' => count($pendingGlobal),
                'pending_global_total' => $pendingGlobalTotal,
                'facturapi_configured' => $facturapi->isConfigured(),
                'facturapi_live' => $facturapi->isLiveMode(),
            ],
            'globalPreview' => [
                'year' => $targetYear,
                'month' => $targetMonth,
                'count' => count($pendingGlobal),
                'total' => $pendingGlobalTotal,
            ],
            'studentsWithFiscal' => $studentsWithFiscal,
            'catalogs' => [
                'usos' => SatCatalogs::usosForFrontend(),
                'formas_pago' => SatCatalogs::formasPagoForFrontend(),
                'motivos_cancelacion' => SatCatalogs::MOTIVOS_CANCELACION,
            ],
        ]);
    }

    public function stampPurchase(Request $request, SatInvoicingManager $manager)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'source_type' => ['required', Rule::in(['enrollment', 'material_shipment'])],
            'source_id' => ['required', 'integer', 'min:1'],
            'cfdi_use' => ['nullable', 'string', Rule::in(array_keys(SatCatalogs::USOS_CFDI))],
            'payment_form' => ['nullable', 'string', Rule::in(array_keys(SatCatalogs::FORMAS_PAGO))],
        ]);

        $student = User::findOrFail($validated['user_id']);

        try {
            $invoice = $manager->stampPurchaseForUser(
                $student,
                $validated['source_type'],
                (int) $validated['source_id'],
                array_filter([
                    'cfdi_use' => $validated['cfdi_use'] ?? null,
                    'payment_form' => $validated['payment_form'] ?? null,
                ]),
                Auth::user(),
                true
            );

            return back()->with('success', "Factura timbrada para {$student->name} (UUID: {$invoice->uuid}).");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function stampManual(Request $request, SatInvoicingManager $manager)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'description' => ['required', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'min:1'],
            'product_key' => ['nullable', 'string', 'max:16'],
            'tax_mode' => ['required', Rule::in(['iva_16', 'iva_0', 'exempt'])],
            'cfdi_use' => ['required', 'string', Rule::in(array_keys(SatCatalogs::USOS_CFDI))],
            'payment_form' => ['required', 'string', Rule::in(array_keys(SatCatalogs::FORMAS_PAGO))],
        ]);

        $student = User::findOrFail($validated['user_id']);

        try {
            $invoice = $manager->stampManualInvoice($student, $validated, Auth::user());

            return back()->with('success', "Factura manual timbrada para {$student->name} (UUID: {$invoice->uuid}).");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function stampGlobal(Request $request, SatInvoicingManager $manager)
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'payment_form' => ['required', 'string', Rule::in(array_keys(SatCatalogs::FORMAS_PAGO))],
        ]);

        try {
            $invoice = $manager->stampGlobalInvoice(
                (int) $validated['year'],
                (int) $validated['month'],
                $validated['payment_form'],
                Auth::user()
            );

            return back()->with('success', "Factura Global timbrada correctamente (UUID: {$invoice->uuid}).");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function cancel(Request $request, SatInvoice $invoice, SatInvoicingManager $manager)
    {
        $validated = $request->validate([
            'motive' => ['required', Rule::in(['01', '02', '03', '04'])],
            'substitution_uuid' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $manager->cancelInvoice(
                $invoice,
                $validated['motive'],
                $validated['substitution_uuid'] ?? null,
                Auth::user()
            );

            return back()->with('success', 'Factura cancelada oficialmente ante el SAT.');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function downloadPdf(SatInvoice $invoice, SatInvoicingManager $manager)
    {
        $binary = $manager->getOrFetchPdf($invoice);
        $filename = 'Factura_'.($invoice->uuid ?: $invoice->id).'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
        ]);
    }

    public function downloadXml(SatInvoice $invoice, SatInvoicingManager $manager)
    {
        $binary = $manager->getOrFetchXml($invoice);
        $filename = 'Factura_'.($invoice->uuid ?: $invoice->id).'.xml';

        return response($binary, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function sendEmail(Request $request, SatInvoice $invoice, FacturapiService $facturapi)
    {
        if (! $invoice->facturapi_invoice_id) {
            return back()->with('error', 'La factura no tiene un ID de Facturapi válido.');
        }

        try {
            $email = $request->input('email') ?: ($invoice->user?->email ?? null);
            $facturapi->sendByEmail($invoice->facturapi_invoice_id, $email);

            return back()->with('success', 'Factura enviada por correo correctamente.');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
