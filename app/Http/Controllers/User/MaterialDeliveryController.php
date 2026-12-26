<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\StudentShippingAddress;
use App\Models\YucatanDeliveryUniversity;
use App\Services\MaterialDeliveryProvisionService;
use App\Services\Shipping\ShippingManagerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Openpay\Data\Openpay;
use Throwable;

class MaterialDeliveryController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        if (! Schema::hasTable('material_shipments')) {
            return Inertia::render('User/MaterialDelivery/Index', [
                'shipments' => [],
                'savedAddress' => null,
                'defaultAddress' => null,
                'yucatanUniversities' => [],
                'openpay' => [
                    'merchantId' => (string) config('openpay.merchant_id', ''),
                    'publicKey' => (string) config('openpay.public_key', ''),
                    'sandbox' => filter_var(config('openpay.sandbox', true), FILTER_VALIDATE_BOOLEAN),
                ],
            ]);
        }

        YucatanDeliveryUniversity::ensureDefaultUniversitiesExist();

        // Auto-provisionar inscripciones activas que incluyan material físico
        $activeEnrollments = Enrollment::query()
            ->with('scheduledCourse.setting')
            ->where('user_id', $user->id)
            ->where('aceptado', 'si')
            ->get();

        $provisionService = app(MaterialDeliveryProvisionService::class);
        foreach ($activeEnrollments as $enrollment) {
            $provisionService->provisionForEnrollment($enrollment);
        }
        $provisionService->syncUnshippedForUser($user);

        $shipments = MaterialShipment::query()
            ->with([
                'scheduledCourse.course:id,titulo',
                'scheduledCourse.setting',
                'deliveryRound',
                'packagePreset',
                'yucatanUniversity',
            ])
            ->where('user_id', $user->id)
            ->where('delivery_mode', '!=', MaterialShipment::MODE_NONE)
            ->orderByDesc('id')
            ->get()
            ->map(fn (MaterialShipment $shipment) => $this->formatShipmentForStudent($shipment))
            ->values()
            ->all();

        $yucatanUniversities = Schema::hasTable('yucatan_delivery_universities')
            ? YucatanDeliveryUniversity::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'short_name', 'city'])
            : [];

        $defaultAddressModel = Schema::hasTable('student_shipping_addresses')
            ? StudentShippingAddress::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->first()
            : null;

        $savedAddress = $defaultAddressModel ? $this->formatAddress($defaultAddressModel->toArray()) : null;

        return Inertia::render('User/MaterialDelivery/Index', [
            'shipments' => $shipments,
            'savedAddress' => $savedAddress,
            'defaultAddress' => $savedAddress,
            'yucatanUniversities' => $yucatanUniversities,
            'openpay' => [
                'merchantId' => (string) config('openpay.merchant_id', ''),
                'publicKey' => (string) config('openpay.public_key', ''),
                'sandbox' => filter_var(config('openpay.sandbox', true), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    public function confirm(Request $request, MaterialShipment $shipment)
    {
        $user = auth()->user();

        if ((int) $shipment->user_id !== (int) $user->id) {
            abort(403);
        }

        if (! empty($shipment->tracking_number) || in_array($shipment->status, [
            MaterialShipment::STATUS_LABEL_CREATED,
            MaterialShipment::STATUS_IN_TRANSIT,
            MaterialShipment::STATUS_DELIVERED,
            MaterialShipment::STATUS_AWAITING_RESHIP_PAYMENT,
            MaterialShipment::STATUS_AWAITING_EXCEPTION_PAYMENT,
        ], true)) {
            return back()->withErrors([
                'delivery_mode' => 'Este envío no puede modificarse en su estado actual (tiene pago pendiente, guía generada o ya fue entregado).',
            ]);
        }

        if (
            $shipment->yucatan_university_id !== null
            && in_array($request->input('delivery_mode'), [MaterialShipment::MODE_HOME_SHIPPING, 'home'], true)
            && $shipment->reship_paid_at === null
        ) {
            return back()->withErrors([
                'delivery_mode' => 'Los alumnos de universidades en Yucatán deben solicitar un envío excepcional para recibir material a domicilio.',
            ]);
        }

        if ($request->input('delivery_mode') === 'home') {
            $request->merge(['delivery_mode' => MaterialShipment::MODE_HOME_SHIPPING]);
        }
        if ($request->missing('ext_number') && $request->filled('exterior_number')) {
            $request->merge(['ext_number' => $request->input('exterior_number')]);
        }
        if ($request->missing('int_number') && $request->filled('interior_number')) {
            $request->merge(['int_number' => $request->input('interior_number')]);
        }

        $validated = $request->validate([
            'delivery_mode' => 'required|in:classroom,home_shipping',
            'disclaimer_accepted' => $request->input('delivery_mode') === MaterialShipment::MODE_HOME_SHIPPING
                ? 'required|accepted'
                : 'nullable',
            'recipient_name' => 'required_if:delivery_mode,home_shipping|nullable|string|max:150',
            'phone' => 'required_if:delivery_mode,home_shipping|nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'street' => 'required_if:delivery_mode,home_shipping|nullable|string|max:180',
            'ext_number' => 'required_if:delivery_mode,home_shipping|nullable|string|max:40',
            'int_number' => 'nullable|string|max:40',
            'neighborhood' => 'required_if:delivery_mode,home_shipping|nullable|string|max:150',
            'postal_code' => ['required_if:delivery_mode,home_shipping', 'nullable', 'regex:/^\d{5}$/'],
            'city' => 'required_if:delivery_mode,home_shipping|nullable|string|max:120',
            'state' => 'required_if:delivery_mode,home_shipping|nullable|string|max:120',
            'references' => 'nullable|string|max:255',
        ], [
            'postal_code.regex' => 'El código postal debe tener exactamente 5 dígitos.',
        ]);

        $round = $shipment->deliveryRound;
        $isLateCutoff = $round && $round->confirmation_deadline !== null
            && now()->startOfDay()->gt($round->confirmation_deadline);

        $addressSnapshot = null;
        if ($validated['delivery_mode'] === MaterialShipment::MODE_HOME_SHIPPING) {
            $addressData = [
                'recipient_name' => $validated['recipient_name'],
                'phone' => $validated['phone'],
                'email' => $validated['email'] ?? $user->email,
                'street' => $validated['street'],
                'ext_number' => $validated['ext_number'],
                'int_number' => $validated['int_number'] ?? null,
                'neighborhood' => $validated['neighborhood'],
                'postal_code' => $validated['postal_code'],
                'city' => $validated['city'],
                'state' => $validated['state'],
                'country_code' => 'MX',
                'references' => $validated['references'] ?? null,
            ];

            if (Schema::hasTable('student_shipping_addresses')) {
                StudentShippingAddress::query()
                    ->where('user_id', $user->id)
                    ->update(['is_default' => false]);

                StudentShippingAddress::query()->create(array_merge($addressData, [
                    'user_id' => $user->id,
                    'is_default' => true,
                ]));
            }

            $addressSnapshot = $addressData;
        }

        $status = $validated['delivery_mode'] === MaterialShipment::MODE_CLASSROOM
            ? MaterialShipment::STATUS_READY_FOR_CLASSROOM
            : MaterialShipment::STATUS_READY_TO_QUOTE;

        $updateData = [
            'delivery_mode' => $validated['delivery_mode'],
            'status' => $status,
            'is_late_cutoff' => $isLateCutoff,
            'confirmed_at' => now(),
            'address_snapshot' => $addressSnapshot,
        ];
        if (Schema::hasColumn('material_shipments', 'disclaimer_accepted_at') && $validated['delivery_mode'] === MaterialShipment::MODE_HOME_SHIPPING) {
            $updateData['disclaimer_accepted_at'] = $shipment->disclaimer_accepted_at ?? now();
        }
        $shipment->update($updateData);

        return back()->with('success', 'Preferencia de entrega confirmada correctamente.');
    }

    public function requestLocalException(Request $request, MaterialShipment $shipment, ShippingManagerService $manager)
    {
        $user = auth()->user();
        if ((int) $shipment->user_id !== (int) $user->id) {
            abort(403);
        }

        if ($request->missing('ext_number') && $request->filled('exterior_number')) {
            $request->merge(['ext_number' => $request->input('exterior_number')]);
        }
        if ($request->missing('int_number') && $request->filled('interior_number')) {
            $request->merge(['int_number' => $request->input('interior_number')]);
        }

        $validated = $request->validate([
            'disclaimer_accepted' => 'required|accepted',
            'recipient_name' => 'required|string|max:150',
            'phone' => 'required|string|max:30',
            'street' => 'required|string|max:180',
            'ext_number' => 'required|string|max:40',
            'int_number' => 'nullable|string|max:40',
            'neighborhood' => 'required|string|max:150',
            'postal_code' => ['required', 'regex:/^\d{5}$/'],
            'city' => 'required|string|max:120',
            'state' => 'required|string|max:120',
            'references' => 'nullable|string|max:255',
        ]);

        $addressSnapshot = [
            'recipient_name' => $validated['recipient_name'],
            'phone' => $validated['phone'],
            'email' => $user->email,
            'street' => $validated['street'],
            'ext_number' => $validated['ext_number'],
            'int_number' => $validated['int_number'] ?? null,
            'neighborhood' => $validated['neighborhood'],
            'postal_code' => $validated['postal_code'],
            'city' => $validated['city'],
            'state' => $validated['state'],
            'country_code' => 'MX',
            'references' => $validated['references'] ?? null,
        ];

        $shipment->update([
            'delivery_mode' => MaterialShipment::MODE_HOME_SHIPPING,
            'is_local_exception_shipping' => true,
            'address_snapshot' => $addressSnapshot,
            'disclaimer_accepted_at' => now(),
            'status' => MaterialShipment::STATUS_AWAITING_EXCEPTION_PAYMENT,
            'paid_by' => 'student',
        ]);

        try {
            $quote = $manager->quoteShipment($shipment->fresh());
            $rates = $quote['rates'] ?? [];
            $recommended = collect($rates)->firstWhere('is_recommended', true) ?? ($rates[0] ?? null);
            if ($recommended && isset($recommended['total'])) {
                $base = (float) $recommended['total'];
                $markup = (float) config('shipping.reship_markup_percent', 10.0);
                $shipment->update([
                    'reship_base_cost' => round($base, 2),
                    'reship_charge_amount' => round($base * (1 + ($markup / 100)), 2),
                ]);
            }
        } catch (Throwable $e) {
            Log::info("Cotización diferida para excepción local #{$shipment->id}: {$e->getMessage()}");
        }

        return back()->with('success', 'Solicitud de envío excepcional registrada.');
    }

    public function payShipping(Request $request, MaterialShipment $shipment)
    {
        $user = Auth::user();
        if ((int) $shipment->user_id !== (int) $user->id) {
            abort(403);
        }

        if ($shipment->reship_paid_at !== null) {
            return back()->withErrors(['payment' => 'Este envío ya se encuentra pagado.']);
        }

        $amount = (float) ($shipment->reship_charge_amount ?? 0);
        if ($amount <= 0) {
            return back()->withErrors(['payment' => 'El monto de envío aún no está listo para cobro en línea.']);
        }

        $validated = $request->validate([
            'token_id' => 'required|string',
            'device_session_id' => 'required|string',
        ]);

        try {
            $sandbox = filter_var(config('openpay.sandbox', true), FILTER_VALIDATE_BOOLEAN);
            Openpay::setProductionMode(! $sandbox);
            $openpay = Openpay::getInstance(
                (string) config('openpay.merchant_id'),
                (string) config('openpay.private_key'),
                (string) config('openpay.country', 'MX'),
                $request->ip() ?: '127.0.0.1'
            );

            $orderId = 'SHIP-'.$shipment->id.'-'.time();
            $charge = $openpay->charges->create([
                'method' => 'card',
                'source_id' => $validated['token_id'],
                'amount' => $amount,
                'currency' => config('openpay.currency', 'MXN'),
                'description' => 'Envío de material didáctico Sapius #'.$shipment->id,
                'device_session_id' => $validated['device_session_id'],
                'order_id' => $orderId,
                'redirect_url' => route('alumno.envios.payment.callback'),
                'use_3d_secure' => true,
                'customer' => [
                    'name' => $user->nombre_completo ?: $user->name ?: 'Estudiante',
                    'email' => $user->email,
                ],
            ]);

            if (! empty($charge->payment_method->url)) {
                session([
                    'shipping_openpay_charge_id' => $charge->id,
                    'shipping_openpay_shipment_id' => $shipment->id,
                    'shipping_openpay_order_id' => $orderId,
                    'shipping_openpay_amount' => $amount,
                ]);

                return Inertia::location($charge->payment_method->url);
            }

            if ($charge->status === 'completed') {
                $shipment->update([
                    'reship_paid_at' => now(),
                    'reship_payment_reference' => $charge->id,
                    'status' => MaterialShipment::STATUS_READY_TO_QUOTE,
                ]);

                return back()->with('success', 'Pago de envío confirmado. Tu envío ya está listo para procesarse.');
            }

            return back()->withErrors(['payment' => 'El pago no pudo ser completado.']);
        } catch (Throwable $e) {
            $privateKey = (string) config('openpay.private_key', '');
            $safeMsg = $privateKey !== '' ? str_replace($privateKey, '[REDACTED]', $e->getMessage()) : $e->getMessage();
            Log::error("Error procesando pago de envío #{$shipment->id}: {$safeMsg}");

            return back()->withErrors(['payment' => 'No se pudo procesar el pago del envío. Intenta nuevamente o usa otra tarjeta.']);
        }
    }

    public function paymentCallback(Request $request)
    {
        $chargeId = (string) $request->query('id', '');
        $sessionChargeId = (string) session('shipping_openpay_charge_id', '');
        $shipmentId = (int) session('shipping_openpay_shipment_id', 0);
        $expectedOrderId = (string) session('shipping_openpay_order_id', '');
        $expectedAmount = (float) session('shipping_openpay_amount', 0);

        if ($chargeId === '' || $sessionChargeId === '' || ! hash_equals($sessionChargeId, $chargeId) || $shipmentId <= 0) {
            return redirect()->route('alumno.envios.index')->with('error', 'No se pudo validar el pago de envío.');
        }

        $shipment = MaterialShipment::where('id', $shipmentId)->where('user_id', Auth::id())->first();
        if (! $shipment) {
            return redirect()->route('alumno.envios.index')->with('error', 'Envío no encontrado.');
        }

        try {
            $sandbox = filter_var(config('openpay.sandbox', true), FILTER_VALIDATE_BOOLEAN);
            Openpay::setProductionMode(! $sandbox);
            $openpay = Openpay::getInstance(
                (string) config('openpay.merchant_id'),
                (string) config('openpay.private_key'),
                (string) config('openpay.country', 'MX'),
                $request->ip() ?: '127.0.0.1'
            );

            $charge = $openpay->charges->get($sessionChargeId);
            $orderMatches = $expectedOrderId === '' || (string) ($charge->order_id ?? '') === $expectedOrderId;
            $amountMatches = $expectedAmount <= 0 || round((float) ($charge->amount ?? 0), 2) === round($expectedAmount, 2);

            if (($charge->status ?? null) === 'completed' && $orderMatches && $amountMatches) {
                if ($shipment->reship_paid_at === null) {
                    $shipment->update([
                        'reship_paid_at' => now(),
                        'reship_payment_reference' => $charge->id,
                        'status' => MaterialShipment::STATUS_READY_TO_QUOTE,
                    ]);
                }
                session()->forget(['shipping_openpay_charge_id', 'shipping_openpay_shipment_id', 'shipping_openpay_order_id', 'shipping_openpay_amount']);

                return redirect()->route('alumno.envios.index')->with('success', 'Pago de envío confirmado correctamente.');
            }
        } catch (Throwable $e) {
            Log::error("Error en callback OpenPay de envío #{$shipmentId}: {$e->getMessage()}");
        }

        return redirect()->route('alumno.envios.index')->with('error', 'El pago no fue completado.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatShipmentForStudent(MaterialShipment $shipment): array
    {
        $allowedRaw = $shipment->scheduledCourse?->setting?->allowed_delivery_modes ?? 'both';
        $allowedModes = match ($allowedRaw) {
            'classroom_only' => 'classroom_only',
            'shipping_only', 'home_only' => 'home_only',
            default => 'both',
        };

        return [
            'id' => $shipment->id,
            'course_title' => (string) ($shipment->scheduledCourse?->course?->titulo ?? 'Curso'),
            'cohort_label' => (string) ($shipment->scheduledCourse?->identificador ?: ('Cohorte #'.$shipment->curso_programado_id)),
            'round_title' => $shipment->deliveryRound?->title,
            'delivery_round' => $shipment->deliveryRound ? [
                'id' => $shipment->deliveryRound->id,
                'title' => $shipment->deliveryRound->title,
            ] : null,
            'confirmation_deadline' => $shipment->deliveryRound?->confirmation_deadline?->format('Y-m-d'),
            'planned_shipping_date' => $shipment->deliveryRound?->planned_shipping_date?->format('Y-m-d'),
            'tracking_available_date' => $shipment->deliveryRound?->tracking_available_date?->format('Y-m-d'),
            'planned_classroom_date' => $shipment->deliveryRound?->planned_classroom_date?->format('Y-m-d'),
            'classroom_time_window' => $shipment->deliveryRound?->classroom_time_window,
            'classroom_location' => $shipment->deliveryRound?->classroom_location,
            'allowed_delivery_modes' => $allowedModes,
            'delivery_mode' => MaterialShipment::toFrontendMode($shipment->delivery_mode),
            'raw_delivery_mode' => $shipment->delivery_mode,
            'status' => $shipment->status,
            'is_late_cutoff' => (bool) $shipment->is_late_cutoff,
            'payment_settled' => $shipment->payment_settled ?? true,
            'docs_validated' => ($shipment->user?->validado ?? 'no') === 'si',
            'disclaimer_accepted' => $shipment->disclaimer_accepted_at !== null,
            'university_name' => $shipment->university_name ?? $shipment->user?->universidad_procedencia,
            'is_yucatan_local' => $shipment->yucatan_university_id !== null,
            'is_local_exception_shipping' => (bool) $shipment->is_local_exception_shipping,
            'yucatan_university' => $shipment->yucatanUniversity ? [
                'id' => $shipment->yucatanUniversity->id,
                'name' => $shipment->yucatanUniversity->name,
                'short_name' => $shipment->yucatanUniversity->short_name,
                'city' => $shipment->yucatanUniversity->city,
                'delivery_point' => $shipment->yucatanUniversity->delivery_point,
                'planned_delivery_at' => $shipment->yucatanUniversity->planned_delivery_at?->format('Y-m-d H:i'),
                'delivery_time_window' => $shipment->yucatanUniversity->delivery_time_window,
                'delivery_instructions' => $shipment->yucatanUniversity->delivery_instructions,
            ] : null,
            'shipment_number' => (int) ($shipment->shipment_number ?? 1),
            'requires_shipping_payment' => in_array($shipment->status, [
                MaterialShipment::STATUS_AWAITING_RESHIP_PAYMENT,
                MaterialShipment::STATUS_AWAITING_EXCEPTION_PAYMENT,
            ], true) && $shipment->reship_paid_at === null,
            'shipping_payment_amount' => $shipment->reship_charge_amount !== null ? (float) $shipment->reship_charge_amount : null,
            'shipping_paid' => $shipment->reship_paid_at !== null,
            'carrier' => $shipment->carrier,
            'tracking_number' => $shipment->tracking_number,
            'tracking_url' => $shipment->tracking_url,
            'address' => is_array($shipment->address_snapshot)
                ? $this->formatAddress($shipment->address_snapshot)
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function formatAddress(array $address): array
    {
        $ext = $address['ext_number'] ?? $address['exterior_number'] ?? '';
        $int = $address['int_number'] ?? $address['interior_number'] ?? '';

        return [
            'recipient_name' => $address['recipient_name'] ?? '',
            'phone' => $address['phone'] ?? '',
            'email' => $address['email'] ?? '',
            'street' => $address['street'] ?? '',
            'ext_number' => $ext,
            'exterior_number' => $ext,
            'int_number' => $int,
            'interior_number' => $int,
            'neighborhood' => $address['neighborhood'] ?? '',
            'postal_code' => $address['postal_code'] ?? '',
            'city' => $address['city'] ?? '',
            'state' => $address['state'] ?? '',
            'references' => $address['references'] ?? '',
        ];
    }
}
