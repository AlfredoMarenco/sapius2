<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\SatInvoice;
use App\Models\UserFiscalProfile;
use App\Services\Invoicing\BillablePurchasesService;
use App\Services\Invoicing\FacturapiService;
use App\Services\Invoicing\SatInvoicingManager;
use App\Support\SatCatalogs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

class BillingController extends Controller
{
    public function index(BillablePurchasesService $purchasesService, FacturapiService $facturapi)
    {
        $user = Auth::user();
        $profile = UserFiscalProfile::where('user_id', $user->id)->first();

        $invoices = SatInvoice::where('user_id', $user->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (SatInvoice $inv) => [
                'id' => $inv->id,
                'uuid' => $inv->uuid,
                'series' => $inv->series,
                'folio_number' => $inv->folio_number,
                'status' => $inv->status,
                'receiver_rfc' => $inv->receiver_rfc,
                'receiver_legal_name' => $inv->receiver_legal_name,
                'cfdi_use' => $inv->cfdi_use,
                'payment_form' => $inv->payment_form,
                'total' => $inv->total,
                'concept_description' => $inv->concept_description,
                'stamped_at' => $inv->stamped_at?->format('d/m/Y H:i'),
                'is_live' => $inv->is_live,
            ])
            ->values()
            ->all();

        return Inertia::render('User/Billing/Index', [
            'fiscalProfile' => $profile ? [
                'rfc' => $profile->rfc,
                'legal_name' => $profile->legal_name,
                'tax_regime' => $profile->tax_regime,
                'postal_code' => $profile->postal_code,
                'default_cfdi_use' => $profile->default_cfdi_use,
                'default_payment_form' => $profile->default_payment_form,
                'billing_email' => $profile->billing_email ?: $user->email,
            ] : null,
            'purchases' => $purchasesService->getStudentPurchases($user),
            'invoices' => $invoices,
            'facturapiConfigured' => $facturapi->isConfigured(),
            'catalogs' => [
                'usos' => SatCatalogs::usosForFrontend(),
                'formas_pago' => SatCatalogs::formasPagoForFrontend(),
            ],
        ]);
    }

    public function stamp(Request $request, SatInvoicingManager $manager)
    {
        $validated = $request->validate([
            'source_type' => ['required', Rule::in(['enrollment', 'material_shipment'])],
            'source_id' => ['required', 'integer', 'min:1'],
            'cfdi_use' => ['required', 'string', Rule::in(array_keys(SatCatalogs::USOS_CFDI))],
            'payment_form' => ['required', 'string', Rule::in(array_keys(SatCatalogs::FORMAS_PAGO))],
            'email' => ['nullable', 'email', 'max:180'],
        ]);

        try {
            $invoice = $manager->stampPurchaseForUser(
                Auth::user(),
                $validated['source_type'],
                (int) $validated['source_id'],
                [
                    'cfdi_use' => $validated['cfdi_use'],
                    'payment_form' => $validated['payment_form'],
                    'email' => $validated['email'] ?? null,
                ],
                Auth::user(),
                false
            );

            return back()->with('success', "Factura timbrada correctamente ante el SAT (UUID: {$invoice->uuid}).");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function downloadPdf(SatInvoice $invoice, SatInvoicingManager $manager)
    {
        if ((int) $invoice->user_id !== (int) Auth::id()) {
            abort(404);
        }

        $binary = $manager->getOrFetchPdf($invoice);
        $filename = 'Factura_'.($invoice->uuid ?: $invoice->id).'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
        ]);
    }

    public function downloadXml(SatInvoice $invoice, SatInvoicingManager $manager)
    {
        if ((int) $invoice->user_id !== (int) Auth::id()) {
            abort(404);
        }

        $binary = $manager->getOrFetchXml($invoice);
        $filename = 'Factura_'.($invoice->uuid ?: $invoice->id).'.xml';

        return response($binary, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function sendEmail(Request $request, SatInvoice $invoice, FacturapiService $facturapi)
    {
        if ((int) $invoice->user_id !== (int) Auth::id()) {
            abort(404);
        }

        if (! $invoice->facturapi_invoice_id) {
            return back()->with('error', 'La factura no tiene un ID de Facturapi válido.');
        }

        try {
            $email = $request->input('email') ?: Auth::user()->email;
            $facturapi->sendByEmail($invoice->facturapi_invoice_id, $email);

            return back()->with('success', "Factura enviada por correo a {$email}.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
