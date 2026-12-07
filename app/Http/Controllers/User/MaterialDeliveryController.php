<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\StudentShippingAddress;
use App\Services\MaterialDeliveryProvisionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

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
            ]);
        }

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

        $shipments = MaterialShipment::query()
            ->with([
                'scheduledCourse.course:id,titulo',
                'scheduledCourse.setting',
                'deliveryRound',
                'packagePreset',
            ])
            ->where('user_id', $user->id)
            ->where('delivery_mode', '!=', MaterialShipment::MODE_NONE)
            ->orderByDesc('id')
            ->get()
            ->map(fn (MaterialShipment $shipment) => $this->formatShipmentForStudent($shipment))
            ->values()
            ->all();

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
        ], true)) {
            return back()->withErrors([
                'delivery_mode' => 'Este envío ya cuenta con guía generada o fue entregado y no puede modificarse.',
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

        $shipment->update([
            'delivery_mode' => $validated['delivery_mode'],
            'status' => $status,
            'is_late_cutoff' => $isLateCutoff,
            'confirmed_at' => now(),
            'address_snapshot' => $addressSnapshot,
        ]);

        return back()->with('success', 'Preferencia de entrega confirmada correctamente.');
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
            'planned_classroom_date' => $shipment->deliveryRound?->planned_classroom_date?->format('Y-m-d'),
            'classroom_time_window' => $shipment->deliveryRound?->classroom_time_window,
            'classroom_location' => $shipment->deliveryRound?->classroom_location,
            'allowed_delivery_modes' => $allowedModes,
            'delivery_mode' => MaterialShipment::toFrontendMode($shipment->delivery_mode),
            'raw_delivery_mode' => $shipment->delivery_mode,
            'status' => $shipment->status,
            'is_late_cutoff' => (bool) $shipment->is_late_cutoff,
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
