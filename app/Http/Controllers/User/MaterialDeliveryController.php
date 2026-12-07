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
            ->orderByDesc('id')
            ->get();

        $defaultAddress = Schema::hasTable('student_shipping_addresses')
            ? StudentShippingAddress::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->first()
            : null;

        return Inertia::render('User/MaterialDelivery/Index', [
            'shipments' => $shipments,
            'defaultAddress' => $defaultAddress,
        ]);
    }

    public function confirm(Request $request, MaterialShipment $shipment)
    {
        $user = auth()->user();

        if ((int) $shipment->user_id !== (int) $user->id) {
            abort(403);
        }

        if (! empty($shipment->tracking_number) || $shipment->status === MaterialShipment::STATUS_DELIVERED) {
            return back()->withErrors([
                'delivery_mode' => 'Este envío ya cuenta con guía generada o fue entregado y no puede modificarse.',
            ]);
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
}
