<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaterialShipment;
use App\Models\ScheduledCourse;
use App\Models\ShippingPackagePreset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class MaterialDeliveryController extends Controller
{
    public function index(Request $request)
    {
        if (! Schema::hasTable('material_shipments')) {
            return Inertia::render('Admin/MaterialDelivery/Index', [
                'shipments' => [],
                'presets' => [],
                'cohorts' => [],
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
            'presets' => $presets,
            'cohorts' => $cohorts,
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

    public function storeManualGuide(Request $request, MaterialShipment $shipment)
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

        return back()->with('success', 'Guía manual registrada correctamente.');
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
