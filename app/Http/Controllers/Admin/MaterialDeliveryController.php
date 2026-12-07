<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaterialShipment;
use App\Models\ScheduledCourse;
use App\Models\ShippingPackagePreset;
use App\Services\Shipping\ShippingManagerService;
use App\Services\Shipping\ShippingOriginService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Throwable;

class MaterialDeliveryController extends Controller
{
    public function index(Request $request, ShippingManagerService $manager, ShippingOriginService $originService)
    {
        if (! Schema::hasTable('material_shipments')) {
            return Inertia::render('Admin/MaterialDelivery/Index', [
                'shipments' => [],
                'classroomShipments' => [],
                'presets' => [],
                'packagePresets' => [],
                'cohorts' => [],
                'providersStatus' => $manager->providersStatus(),
                'originAddress' => $originService->getOrigin(),
                'filters' => [],
                'migrationPending' => true,
            ]);
        }

        ShippingPackagePreset::ensureDefaultExists();

        $query = MaterialShipment::query()
            ->with([
                'user:id,name,nombre_completo,email,phone',
                'scheduledCourse.course:id,titulo',
                'deliveryRound',
                'packagePreset',
                'deliveredBy:id,name,nombre_completo',
            ])
            ->orderByDesc('id');

        if ($request->filled('curso_programado_id')) {
            $query->where('curso_programado_id', (int) $request->input('curso_programado_id'));
        }

        if ($request->filled('delivery_mode')) {
            $query->where('delivery_mode', (string) $request->input('delivery_mode'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->boolean('only_late')) {
            $query->where('is_late_cutoff', true);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('tracking_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('nombre_completo', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $shipments = $query->paginate(30)->withQueryString();

        $presets = Schema::hasTable('shipping_package_presets')
            ? ShippingPackagePreset::query()->orderBy('name')->get()
            : collect();

        $packagePresets = $presets->map(fn (ShippingPackagePreset $preset) => [
            'id' => $preset->id,
            'name' => $preset->name,
            'description' => $preset->description,
            'weight_kg' => (float) $preset->weight_kg,
            'weight_grams' => (int) round((float) $preset->weight_kg * 1000),
            'length_cm' => (float) $preset->length_cm,
            'width_cm' => (float) $preset->width_cm,
            'height_cm' => (float) $preset->height_cm,
            'sat_consignment_note' => $preset->sat_consignment_note,
            'sat_package_type' => $preset->sat_package_type,
            'declared_value' => (float) $preset->declared_value,
            'is_active' => (bool) $preset->is_active,
        ]);

        $classroomShipments = MaterialShipment::query()
            ->with([
                'user:id,name,nombre_completo,email,phone',
                'scheduledCourse.course:id,titulo',
                'deliveredBy:id,name,nombre_completo',
            ])
            ->where('delivery_mode', MaterialShipment::MODE_CLASSROOM)
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $cohorts = ScheduledCourse::query()
            ->with('course:id,titulo')
            ->where('activo', 'si')
            ->orderByDesc('fecha_inicio')
            ->get(['id', 'curso_id', 'identificador', 'fecha_inicio'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'label' => trim(($c->course?->titulo ?? 'Curso').' - '.($c->identificador ?: $c->id)),
            ]);

        return Inertia::render('Admin/MaterialDelivery/Index', [
            'shipments' => $shipments,
            'classroomShipments' => $classroomShipments,
            'presets' => $presets,
            'packagePresets' => $packagePresets,
            'cohorts' => $cohorts,
            'providersStatus' => $manager->providersStatus(),
            'originAddress' => $originService->getOrigin(),
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'curso_programado_id' => $request->input('curso_programado_id') ? (int) $request->input('curso_programado_id') : null,
                'delivery_mode' => (string) $request->input('delivery_mode', ''),
                'status' => (string) $request->input('status', ''),
                'only_late' => $request->boolean('only_late'),
            ],
            'migrationPending' => false,
        ]);
    }

    public function markClassroomDelivered(Request $request, MaterialShipment $shipment)
    {
        $validated = $request->validate([
            'delivery_notes' => 'nullable|string|max:500',
        ]);

        $shipment->update([
            'delivery_mode' => MaterialShipment::MODE_CLASSROOM,
            'status' => MaterialShipment::STATUS_DELIVERED,
            'delivered_at' => now(),
            'delivered_by_user_id' => auth()->id(),
            'delivery_notes' => $validated['delivery_notes'] ?? $shipment->delivery_notes,
        ]);

        return back()->with('success', 'Entrega en aula registrada.');
    }

    public function revertClassroom(MaterialShipment $shipment)
    {
        $shipment->update([
            'status' => MaterialShipment::STATUS_READY_FOR_CLASSROOM,
            'delivered_at' => null,
            'delivered_by_user_id' => null,
        ]);

        return back()->with('success', 'Entrega en aula revertida.');
    }

    public function updateMode(Request $request, MaterialShipment $shipment)
    {
        $validated = $request->validate([
            'delivery_mode' => 'required|in:pending_choice,classroom,home_shipping',
            'package_preset_id' => 'nullable|integer|exists:shipping_package_presets,id',
        ]);

        $status = match ($validated['delivery_mode']) {
            MaterialShipment::MODE_CLASSROOM => MaterialShipment::STATUS_READY_FOR_CLASSROOM,
            MaterialShipment::MODE_HOME_SHIPPING => MaterialShipment::STATUS_READY_TO_QUOTE,
            default => MaterialShipment::STATUS_PENDING_STUDENT,
        };

        $shipment->update([
            'delivery_mode' => $validated['delivery_mode'],
            'status' => $status,
            'package_preset_id' => $validated['package_preset_id'] ?? $shipment->package_preset_id,
            'confirmed_at' => $validated['delivery_mode'] !== MaterialShipment::MODE_PENDING_CHOICE ? now() : null,
        ]);

        return back()->with('success', 'Modalidad de entrega actualizada.');
    }

    public function storeManualGuide(Request $request, MaterialShipment $shipment, ShippingManagerService $manager)
    {
        $validated = $request->validate([
            'carrier' => 'required|string|max:80',
            'service_level' => 'nullable|string|max:100',
            'tracking_number' => 'required|string|max:120',
            'tracking_url' => 'nullable|url|max:500',
            'label_url' => 'nullable|url|max:500',
            'shipping_cost' => 'nullable|numeric|min:0',
            'delivery_notes' => 'nullable|string|max:500',
        ]);

        $shipment->update([
            'delivery_mode' => MaterialShipment::MODE_HOME_SHIPPING,
            'provider' => 'manual',
            'carrier' => $validated['carrier'],
            'service_level' => $validated['service_level'] ?? null,
            'tracking_number' => $validated['tracking_number'],
            'tracking_url' => $validated['tracking_url'] ?? null,
            'label_url' => $validated['label_url'] ?? null,
            'shipping_cost' => $validated['shipping_cost'] ?? $shipment->shipping_cost,
            'delivery_notes' => $validated['delivery_notes'] ?? $shipment->delivery_notes,
            'status' => MaterialShipment::STATUS_LABEL_CREATED,
        ]);

        $shipment->refresh();
        if (! empty($shipment->tracking_number)) {
            $manager->sendDispatchedEmail($shipment);
        }

        return back()->with('success', 'Guía manual registrada correctamente.');
    }

    public function quoteShipment(MaterialShipment $shipment, ShippingManagerService $manager)
    {
        try {
            $result = $manager->quoteShipment($shipment);

            return response()->json($result);
        } catch (Throwable $e) {
            return response()->json([
                'rates' => [],
                'errors' => [['provider' => 'system', 'message' => $e->getMessage()]],
            ], 422);
        }
    }

    public function emitLabel(Request $request, MaterialShipment $shipment, ShippingManagerService $manager)
    {
        $validated = $request->validate([
            'provider' => 'required|string|in:skydropx,solo_envios',
            'rate_id' => 'required|string|max:150',
            'quotation_id' => 'nullable|string|max:150',
            'quoted_total' => 'nullable|numeric|min:0',
            'carrier_name' => 'nullable|string|max:100',
            'service_name' => 'nullable|string|max:100',
        ]);

        try {
            $manager->emitLabel(
                $shipment,
                $validated['provider'],
                $validated['rate_id'],
                $validated['quotation_id'] ?? null,
                isset($validated['quoted_total']) ? (float) $validated['quoted_total'] : null,
                $validated['carrier_name'] ?? null,
                $validated['service_name'] ?? null,
            );

            return back()->with('success', 'Guía emitida correctamente.');
        } catch (Throwable $e) {
            return back()->withErrors(['shipping' => $e->getMessage()]);
        }
    }

    public function syncTracking(MaterialShipment $shipment, ShippingManagerService $manager)
    {
        try {
            $manager->syncTracking($shipment);

            return back()->with('success', 'Rastreo actualizado.');
        } catch (Throwable $e) {
            return back()->withErrors(['shipping' => $e->getMessage()]);
        }
    }

    public function downloadLabel(MaterialShipment $shipment)
    {
        if ($shipment->label_local_path) {
            $fullPath = storage_path('app/'.$shipment->label_local_path);
            if (File::exists($fullPath)) {
                return response()->file($fullPath, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="guia-envio-'.$shipment->id.'.pdf"',
                ]);
            }
        }

        if ($shipment->label_url) {
            return redirect()->away($shipment->label_url);
        }

        abort(404, 'La guía aún no está disponible.');
    }

    public function updateOrigin(Request $request, ShippingOriginService $originService)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'company' => 'nullable|string|max:120',
            'phone' => 'required|string|max:30',
            'email' => 'required|email|max:120',
            'street' => 'required|string|max:150',
            'ext_number' => 'nullable|string|max:30',
            'int_number' => 'nullable|string|max:30',
            'neighborhood' => 'required|string|max:120',
            'postal_code' => 'required|string|max:12',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'country_code' => 'nullable|string|size:2',
        ]);

        $originService->saveOrigin($validated);

        return back()->with('success', 'Dirección remitente actualizada.');
    }

    public function storePreset(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:255',
            'weight_kg' => 'required|numeric|min:0.01',
            'length_cm' => 'required|numeric|min:1',
            'width_cm' => 'required|numeric|min:1',
            'height_cm' => 'required|numeric|min:1',
            'sat_consignment_note' => 'nullable|string|max:32',
            'sat_package_type' => 'nullable|string|max:32',
            'declared_value' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        ShippingPackagePreset::query()->create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'weight_kg' => $validated['weight_kg'],
            'length_cm' => $validated['length_cm'],
            'width_cm' => $validated['width_cm'],
            'height_cm' => $validated['height_cm'],
            'sat_consignment_note' => $validated['sat_consignment_note'] ?? '55101500',
            'sat_package_type' => $validated['sat_package_type'] ?? '4G',
            'declared_value' => $validated['declared_value'] ?? 500.00,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return back()->with('success', 'Preset de paquete creado.');
    }

    public function updatePreset(Request $request, ShippingPackagePreset $preset)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:255',
            'weight_kg' => 'required|numeric|min:0.01',
            'length_cm' => 'required|numeric|min:1',
            'width_cm' => 'required|numeric|min:1',
            'height_cm' => 'required|numeric|min:1',
            'sat_consignment_note' => 'nullable|string|max:32',
            'sat_package_type' => 'nullable|string|max:32',
            'declared_value' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $preset->update($validated);

        return back()->with('success', 'Preset de paquete actualizado.');
    }

    public function destroyPreset(ShippingPackagePreset $preset)
    {
        $preset->update(['is_active' => false]);

        return back()->with('success', 'Preset desactivado.');
    }
}
