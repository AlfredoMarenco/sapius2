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
                'user',
                'scheduledCourse.course:id,titulo',
                'deliveryRound',
                'packagePreset',
                'deliveredBy',
            ])
            ->orderByDesc('id');

        $cohortId = $request->input('scheduled_course_id') ?? $request->input('curso_programado_id');
        if (! empty($cohortId)) {
            $query->where('curso_programado_id', (int) $cohortId);
        }

        if ($request->filled('delivery_mode')) {
            $query->where('delivery_mode', (string) $request->input('delivery_mode'));
        }

        if ($request->filled('status')) {
            $statusFilter = (string) $request->input('status');
            if ($statusFilter === 'address_confirmed') {
                $query->whereIn('status', ['address_confirmed', MaterialShipment::STATUS_READY_TO_QUOTE]);
            } else {
                $query->where('status', $statusFilter);
            }
        }

        $lateOnly = $request->boolean('late_only') || $request->boolean('only_late');
        if ($lateOnly) {
            $query->where('is_late_cutoff', true);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $hasNombre = Schema::hasColumn('users', 'nombre');
            $hasApellido = Schema::hasColumn('users', 'apellido');
            $hasUsername = Schema::hasColumn('users', 'username');
            $hasName = Schema::hasColumn('users', 'name');
            $hasEmail = Schema::hasColumn('users', 'email');

            $query->where(function ($q) use ($search, $hasNombre, $hasApellido, $hasUsername, $hasName, $hasEmail) {
                $q->where('tracking_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search, $hasNombre, $hasApellido, $hasUsername, $hasName, $hasEmail) {
                        $uq->where(function ($inner) use ($search, $hasNombre, $hasApellido, $hasUsername, $hasName, $hasEmail) {
                            $applied = false;
                            foreach ([
                                [$hasEmail, 'email'],
                                [$hasNombre, 'nombre'],
                                [$hasApellido, 'apellido'],
                                [$hasUsername, 'username'],
                                [$hasName, 'name'],
                            ] as [$exists, $col]) {
                                if (! $exists) {
                                    continue;
                                }
                                if (! $applied) {
                                    $inner->where($col, 'like', "%{$search}%");
                                    $applied = true;
                                } else {
                                    $inner->orWhere($col, 'like', "%{$search}%");
                                }
                            }
                        });
                    });
            });
        }

        $paginator = $query->paginate(50)->withQueryString();
        $shipments = collect($paginator->items())
            ->map(fn (MaterialShipment $shipment) => $this->formatShipmentForAdmin($shipment))
            ->values()
            ->all();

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
                'user',
                'scheduledCourse.course:id,titulo',
                'deliveryRound',
                'packagePreset',
                'deliveredBy',
            ])
            ->where('delivery_mode', MaterialShipment::MODE_CLASSROOM)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (MaterialShipment $shipment) => $this->formatShipmentForAdmin($shipment))
            ->values()
            ->all();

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
            'shipmentsPagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'classroomShipments' => $classroomShipments,
            'presets' => $presets,
            'packagePresets' => $packagePresets,
            'cohorts' => $cohorts,
            'providersStatus' => $manager->providersStatus(),
            'originAddress' => $originService->getOrigin(),
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'scheduled_course_id' => $cohortId ? (int) $cohortId : null,
                'curso_programado_id' => $cohortId ? (int) $cohortId : null,
                'delivery_mode' => (string) $request->input('delivery_mode', ''),
                'status' => (string) $request->input('status', ''),
                'late_only' => $lateOnly,
                'only_late' => $lateOnly,
            ],
            'migrationPending' => false,
        ]);
    }

    public function markClassroomDelivered(Request $request, MaterialShipment $shipment)
    {
        $validated = $request->validate([
            'delivery_notes' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:500',
        ]);

        $notes = $validated['delivery_notes'] ?? $validated['notes'] ?? $shipment->delivery_notes;

        $shipment->update([
            'delivery_mode' => MaterialShipment::MODE_CLASSROOM,
            'status' => MaterialShipment::STATUS_DELIVERED,
            'delivered_at' => now(),
            'delivered_by_user_id' => auth()->id(),
            'delivery_notes' => $notes,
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
            'delivery_mode' => 'required|in:pending_choice,classroom,home_shipping,home,none',
            'package_preset_id' => 'nullable|integer|exists:shipping_package_presets,id',
        ]);

        $normalizedMode = $validated['delivery_mode'] === 'home'
            ? MaterialShipment::MODE_HOME_SHIPPING
            : $validated['delivery_mode'];

        $status = match ($normalizedMode) {
            MaterialShipment::MODE_CLASSROOM => MaterialShipment::STATUS_READY_FOR_CLASSROOM,
            MaterialShipment::MODE_HOME_SHIPPING => MaterialShipment::STATUS_READY_TO_QUOTE,
            MaterialShipment::MODE_NONE => MaterialShipment::STATUS_CANCELLED,
            default => MaterialShipment::STATUS_PENDING_STUDENT,
        };

        $shipment->update([
            'delivery_mode' => $normalizedMode,
            'status' => $status,
            'package_preset_id' => $validated['package_preset_id'] ?? $shipment->package_preset_id,
            'confirmed_at' => $normalizedMode !== MaterialShipment::MODE_PENDING_CHOICE ? now() : null,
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
            'provider' => 'required|string|in:skydropx,solo_envios,soloenvios',
            'rate_id' => 'required|string|max:150',
            'quotation_id' => 'nullable|string|max:150',
            'quoted_total' => 'nullable|numeric|min:0',
            'total' => 'nullable|numeric|min:0',
            'carrier_name' => 'nullable|string|max:100',
            'service_name' => 'nullable|string|max:100',
        ]);

        $provider = $validated['provider'] === 'soloenvios' ? 'solo_envios' : $validated['provider'];
        $quotedTotal = $validated['quoted_total'] ?? $validated['total'] ?? null;

        try {
            $manager->emitLabel(
                $shipment,
                $provider,
                $validated['rate_id'],
                $validated['quotation_id'] ?? null,
                $quotedTotal !== null ? (float) $quotedTotal : null,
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
        if ($request->missing('weight_kg') && $request->filled('weight_grams')) {
            $request->merge([
                'weight_kg' => round(((float) $request->input('weight_grams')) / 1000, 3),
            ]);
        }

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
        if ($request->missing('weight_kg') && $request->filled('weight_grams')) {
            $request->merge([
                'weight_kg' => round(((float) $request->input('weight_grams')) / 1000, 3),
            ]);
        }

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

    /**
     * @return array<string, mixed>
     */
    private function formatShipmentForAdmin(MaterialShipment $shipment): array
    {
        $studentName = trim((string) ($shipment->user?->nombre_completo ?: $shipment->user?->name ?: $shipment->user?->email ?: 'Alumno #'.$shipment->user_id));

        return [
            'id' => $shipment->id,
            'user_id' => $shipment->user_id,
            'student_name' => $studentName,
            'student_email' => (string) ($shipment->user?->email ?? ''),
            'student_phone' => (string) ($shipment->user?->phone ?? ''),
            'course_title' => (string) ($shipment->scheduledCourse?->course?->titulo ?? 'Curso'),
            'cohort_label' => (string) ($shipment->scheduledCourse?->identificador ?: ('Cohorte #'.$shipment->curso_programado_id)),
            'scheduled_course_id' => (int) $shipment->curso_programado_id,
            'curso_programado_id' => (int) $shipment->curso_programado_id,
            'round_title' => $shipment->deliveryRound?->title,
            'raw_delivery_mode' => $shipment->delivery_mode,
            'delivery_mode' => MaterialShipment::toFrontendMode($shipment->delivery_mode),
            'status' => $shipment->status,
            'is_late_cutoff' => (bool) $shipment->is_late_cutoff,
            'address_summary' => $this->formatAddressSummary($shipment),
            'address_snapshot' => $shipment->address_snapshot,
            'provider' => $shipment->provider,
            'carrier' => $shipment->carrier,
            'service_level' => $shipment->service_level,
            'tracking_number' => $shipment->tracking_number,
            'tracking_url' => $shipment->tracking_url,
            'label_url' => $shipment->label_url,
            'has_local_label' => ! empty($shipment->label_local_path),
            'shipping_cost' => $shipment->shipping_cost,
            'classroom_notes' => $shipment->delivery_notes,
            'delivery_notes' => $shipment->delivery_notes,
            'package_preset_id' => $shipment->package_preset_id,
            'package_preset_name' => $shipment->packagePreset?->name,
        ];
    }

    private function formatAddressSummary(MaterialShipment $shipment): ?string
    {
        $snap = is_array($shipment->address_snapshot) ? $shipment->address_snapshot : [];
        $street = trim((string) ($snap['street'] ?? ''));
        $ext = trim((string) ($snap['ext_number'] ?? $snap['exterior_number'] ?? ''));
        $int = trim((string) ($snap['int_number'] ?? $snap['interior_number'] ?? ''));
        $neighborhood = trim((string) ($snap['neighborhood'] ?? ''));
        $postal = trim((string) ($snap['postal_code'] ?? ''));
        $city = trim((string) ($snap['city'] ?? ''));
        $state = trim((string) ($snap['state'] ?? ''));

        if ($street === '' && $postal === '') {
            return null;
        }

        $line1 = trim($street.($ext !== '' ? " #{$ext}" : '').($int !== '' ? " Int. {$int}" : ''));
        $parts = array_filter([
            $line1,
            $neighborhood !== '' ? "Col. {$neighborhood}" : '',
            $postal !== '' ? "CP {$postal}" : '',
            $city,
            $state,
        ]);

        return $parts !== [] ? implode(', ', $parts) : null;
    }
}
