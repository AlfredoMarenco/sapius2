<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\UserFiscalProfile;
use App\Services\Invoicing\ConstanciaFiscalParserService;
use App\Support\SafeUploadValidator;
use App\Support\SatCatalogs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class FiscalProfileController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();
        $profile = UserFiscalProfile::where('user_id', $user->id)->first();

        return Inertia::render('settings/fiscal', [
            'profile' => $profile ? [
                'person_type' => $profile->person_type,
                'rfc' => $profile->rfc,
                'legal_name' => $profile->legal_name,
                'tax_regime' => $profile->tax_regime,
                'postal_code' => $profile->postal_code,
                'default_cfdi_use' => $profile->default_cfdi_use,
                'default_payment_form' => $profile->default_payment_form,
                'billing_email' => $profile->billing_email ?: $user->email,
                'has_constancia' => ! empty($profile->constancia_pdf_path),
                'constancia_uploaded_at' => $profile->constancia_uploaded_at?->format('d/m/Y H:i'),
            ] : [
                'person_type' => 'fisica',
                'rfc' => '',
                'legal_name' => mb_strtoupper((string) ($user->nombre_completo ?: $user->name ?: ''), 'UTF-8'),
                'tax_regime' => '612',
                'postal_code' => '',
                'default_cfdi_use' => 'G03',
                'default_payment_form' => '04',
                'billing_email' => $user->email,
                'has_constancia' => false,
                'constancia_uploaded_at' => null,
            ],
            'catalogs' => [
                'regimenes' => SatCatalogs::regimenesForFrontend(),
                'usos' => SatCatalogs::usosForFrontend(),
                'formas_pago' => SatCatalogs::formasPagoForFrontend(),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'rfc' => ['required', 'string', 'max:15'],
            'legal_name' => ['required', 'string', 'max:255'],
            'tax_regime' => ['required', 'string', Rule::in(array_keys(SatCatalogs::REGIMENES_FISCALES))],
            'postal_code' => ['required', 'regex:/^\d{5}$/'],
            'default_cfdi_use' => ['required', 'string', Rule::in(array_keys(SatCatalogs::USOS_CFDI))],
            'default_payment_form' => ['required', 'string', Rule::in(array_keys(SatCatalogs::FORMAS_PAGO))],
            'billing_email' => ['nullable', 'email', 'max:180'],
        ], [
            'postal_code.regex' => 'El Código Postal fiscal debe tener exactamente 5 dígitos.',
        ]);

        $rfc = SatCatalogs::normalizeRfc($validated['rfc']);
        if (! SatCatalogs::isValidRfc($rfc)) {
            return back()->withErrors([
                'rfc' => 'El RFC no tiene un formato válido ante el SAT (12 caracteres para Persona Moral o 13 para Persona Física).',
            ]);
        }

        if (! SatCatalogs::isValidUsoCfdiForRegimen($validated['default_cfdi_use'], $validated['tax_regime'])) {
            return back()->withErrors([
                'default_cfdi_use' => "El Uso de CFDI ({$validated['default_cfdi_use']}) no es compatible con el Régimen Fiscal ({$validated['tax_regime']}).",
            ]);
        }

        $personType = SatCatalogs::detectPersonTypeFromRfc($rfc);
        $legalName = SatCatalogs::normalizeLegalName($validated['legal_name'], $rfc);

        UserFiscalProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'person_type' => $personType,
                'rfc' => $rfc,
                'legal_name' => $legalName,
                'tax_regime' => $validated['tax_regime'],
                'postal_code' => $validated['postal_code'],
                'default_cfdi_use' => $validated['default_cfdi_use'],
                'default_payment_form' => $validated['default_payment_form'],
                'billing_email' => $validated['billing_email'] ?: $user->email,
            ]
        );

        return back()->with('success', 'Tus datos fiscales SAT se guardaron correctamente.');
    }

    public function parseConstancia(Request $request, ConstanciaFiscalParserService $parser)
    {
        $request->validate([
            'constancia' => ['required', 'file', 'mimes:pdf', 'max:5120'],
        ], [
            'constancia.mimes' => 'La Constancia de Situación Fiscal debe estar en formato PDF.',
            'constancia.max' => 'El archivo PDF no debe superar los 5 MB.',
        ]);

        $user = $request->user();
        $file = $request->file('constancia');
        SafeUploadValidator::assertSafeOfficeOrPdf($file, ['pdf'], 'constancia');
        $storedPath = $file->storeAs(
            'fiscal/constancias',
            "constancia-user-{$user->id}.pdf",
            'local'
        );

        $absolutePath = Storage::disk('local')->path($storedPath);
        $parsed = $parser->parsePdf($absolutePath);

        $profile = UserFiscalProfile::where('user_id', $user->id)->first();
        if ($profile) {
            $profile->update([
                'constancia_pdf_path' => $storedPath,
                'constancia_uploaded_at' => now(),
            ]);
        }

        return response()->json([
            'parsed' => $parsed,
            'has_constancia' => true,
        ]);
    }

    public function downloadConstancia(Request $request)
    {
        $profile = UserFiscalProfile::where('user_id', $request->user()->id)->firstOrFail();

        if (! $profile->constancia_pdf_path || ! Storage::disk('local')->exists($profile->constancia_pdf_path)) {
            abort(404, 'No hay una constancia fiscal cargada.');
        }

        return Storage::disk('local')->download(
            $profile->constancia_pdf_path,
            'Constancia_Situacion_Fiscal_'.$profile->rfc.'.pdf'
        );
    }
}
