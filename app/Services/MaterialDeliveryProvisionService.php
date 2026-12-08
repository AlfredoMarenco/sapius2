<?php

namespace App\Services;

use App\Models\CohortDeliveryRound;
use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\ScheduledCourse;
use App\Models\ShippingPackagePreset;
use App\Models\User;
use App\Models\YucatanDeliveryUniversity;
use Illuminate\Support\Facades\Schema;

class MaterialDeliveryProvisionService
{
    public function ensureDefaultRound(ScheduledCourse $cohort): ?CohortDeliveryRound
    {
        if (! Schema::hasTable('cohort_delivery_rounds')) {
            return null;
        }

        $existing = CohortDeliveryRound::query()
            ->where('curso_programado_id', $cohort->id)
            ->where('is_active', true)
            ->orderBy('round_number')
            ->first();

        if ($existing) {
            return $existing;
        }

        $preset = ShippingPackagePreset::ensureDefaultExists();
        $setting = Schema::hasTable('scheduled_course_settings') ? $cohort->setting : null;

        return CohortDeliveryRound::query()->create([
            'curso_programado_id' => $cohort->id,
            'round_number' => 1,
            'title' => 'Entrega Inicial',
            'package_preset_id' => $setting?->default_package_preset_id ?? $preset?->id,
            'is_active' => true,
        ]);
    }

    public function provisionForEnrollment(
        Enrollment $enrollment,
        ?string $explicitDeliveryMode = null,
        ?int $explicitPresetId = null,
        bool $paymentSettled = true
    ): ?MaterialShipment {
        if (! Schema::hasTable('material_shipments') || ! Schema::hasTable('cohort_delivery_rounds')) {
            return null;
        }

        $cohort = $enrollment->scheduledCourse;
        if (! $cohort || ! $cohort->includesPhysicalMaterial()) {
            return null;
        }

        if ($enrollment->aceptado !== 'si') {
            return null;
        }

        $round = $this->ensureDefaultRound($cohort);
        if (! $round) {
            return null;
        }

        YucatanDeliveryUniversity::ensureDefaultUniversitiesExist();
        $user = $enrollment->user;
        $rawUniversity = $user?->universidad_procedencia;
        $matchedUniversity = YucatanDeliveryUniversity::matchByName($rawUniversity);

        $setting = Schema::hasTable('scheduled_course_settings') ? $cohort->setting : null;
        $allowedModes = $setting?->allowed_delivery_modes ?? 'both';

        $deliveryMode = $explicitDeliveryMode;
        if (! $deliveryMode) {
            if ($matchedUniversity) {
                $deliveryMode = MaterialShipment::MODE_CLASSROOM;
            } else {
                $deliveryMode = match ($allowedModes) {
                    'classroom_only' => MaterialShipment::MODE_CLASSROOM,
                    'shipping_only' => MaterialShipment::MODE_HOME_SHIPPING,
                    default => MaterialShipment::MODE_PENDING_CHOICE,
                };
            }
        }

        $status = match ($deliveryMode) {
            MaterialShipment::MODE_CLASSROOM => MaterialShipment::STATUS_READY_FOR_CLASSROOM,
            MaterialShipment::MODE_HOME_SHIPPING => MaterialShipment::STATUS_READY_TO_QUOTE,
            default => MaterialShipment::STATUS_PENDING_STUDENT,
        };

        $isLateCutoff = $round->confirmation_deadline !== null
            && now()->startOfDay()->gt($round->confirmation_deadline);

        $presetId = $explicitPresetId
            ?? $round->package_preset_id
            ?? $setting?->default_package_preset_id
            ?? ShippingPackagePreset::ensureDefaultExists()?->id;

        $paidBy = ($setting?->shipping_payment_mode === 'student_pays') ? 'student' : 'sapius';

        $attributes = [
            'user_id' => $enrollment->user_id,
            'curso_programado_id' => $cohort->id,
            'package_preset_id' => $presetId,
            'delivery_mode' => $deliveryMode,
            'status' => $status,
            'is_late_cutoff' => $isLateCutoff,
            'confirmed_at' => $deliveryMode !== MaterialShipment::MODE_PENDING_CHOICE ? now() : null,
            'paid_by' => $paidBy,
        ];

        if (Schema::hasColumn('material_shipments', 'university_name')) {
            $attributes['university_name'] = $matchedUniversity?->name ?? ($rawUniversity ?: null);
        }
        if (Schema::hasColumn('material_shipments', 'yucatan_university_id')) {
            $attributes['yucatan_university_id'] = $matchedUniversity?->id;
        }
        if (Schema::hasColumn('material_shipments', 'payment_settled')) {
            $attributes['payment_settled'] = $paymentSettled;
        }

        $shipment = MaterialShipment::query()->firstOrCreate(
            [
                'inscripcion_id' => $enrollment->id,
                'delivery_round_id' => $round->id,
            ],
            $attributes
        );

        if (! $shipment->wasRecentlyCreated && $user) {
            $this->syncUnshippedForUser($user);
            $shipment->refresh();
        }

        return $shipment;
    }

    public function syncUnshippedForUser(User $user): void
    {
        if (! Schema::hasTable('material_shipments') || ! Schema::hasTable('yucatan_delivery_universities')) {
            return;
        }

        YucatanDeliveryUniversity::ensureDefaultUniversitiesExist();
        $rawUniversity = trim((string) ($user->universidad_procedencia ?? ''));
        $matchedUniversity = YucatanDeliveryUniversity::matchByName($rawUniversity);

        $shipments = MaterialShipment::query()
            ->with('scheduledCourse.setting')
            ->where('user_id', $user->id)
            ->whereNull('tracking_number')
            ->whereNull('label_url')
            ->whereNotIn('status', [
                MaterialShipment::STATUS_LABEL_CREATED,
                MaterialShipment::STATUS_IN_TRANSIT,
                MaterialShipment::STATUS_DELIVERED,
                'classroom_delivered',
                MaterialShipment::STATUS_CANCELLED,
                MaterialShipment::STATUS_RETURNED_TO_ORIGIN,
                MaterialShipment::STATUS_AWAITING_RESHIP_PAYMENT,
            ])
            ->get();

        foreach ($shipments as $shipment) {
            $updates = [];
            $targetUniName = $matchedUniversity?->name ?? ($rawUniversity !== '' ? $rawUniversity : null);
            $targetUniId = $matchedUniversity?->id;

            if (Schema::hasColumn('material_shipments', 'university_name') && $shipment->university_name !== $targetUniName) {
                $updates['university_name'] = $targetUniName;
            }
            if (Schema::hasColumn('material_shipments', 'yucatan_university_id') && $shipment->yucatan_university_id !== $targetUniId) {
                $updates['yucatan_university_id'] = $targetUniId;
            }

            if ($matchedUniversity === null && ($shipment->yucatan_university_id !== null || $shipment->is_local_exception_shipping)) {
                $updates['is_local_exception_shipping'] = false;
                $updates['reship_base_cost'] = null;
                $updates['reship_charge_amount'] = null;
                $updates['reship_paid_at'] = null;
                $updates['paid_by'] = ($shipment->scheduledCourse?->setting?->shipping_payment_mode === 'student_pays')
                    ? 'student'
                    : 'sapius';

                $hasAddress = is_array($shipment->address_snapshot) && ! empty($shipment->address_snapshot['postal_code']);
                $updates['delivery_mode'] = $hasAddress ? MaterialShipment::MODE_HOME_SHIPPING : MaterialShipment::MODE_PENDING_CHOICE;
                $updates['status'] = $hasAddress ? MaterialShipment::STATUS_READY_TO_QUOTE : MaterialShipment::STATUS_PENDING_STUDENT;
            } elseif ($matchedUniversity !== null && $shipment->yucatan_university_id !== $matchedUniversity->id && ! $shipment->is_local_exception_shipping) {
                $updates['delivery_mode'] = MaterialShipment::MODE_CLASSROOM;
                $updates['status'] = MaterialShipment::STATUS_READY_FOR_CLASSROOM;
                $updates['confirmed_at'] = $shipment->confirmed_at ?? now();
            }

            if ($updates !== []) {
                $shipment->update($updates);
            }
        }
    }

    public function provisionForCohort(ScheduledCourse $cohort): int
    {
        if (! Schema::hasTable('material_shipments') || ! Schema::hasTable('cohort_delivery_rounds')) {
            return 0;
        }

        $cohort->loadMissing('setting');
        if (! $cohort->includesPhysicalMaterial()) {
            return 0;
        }

        $enrollments = Enrollment::query()
            ->with('user')
            ->where('curso_programado_id', $cohort->id)
            ->where('aceptado', 'si')
            ->get();

        $created = 0;
        foreach ($enrollments as $enrollment) {
            $enrollment->setRelation('scheduledCourse', $cohort);
            $shipment = $this->provisionForEnrollment($enrollment);
            if ($shipment && $shipment->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    public function provisionAllPhysicalCohorts(): int
    {
        if (! Schema::hasTable('scheduled_course_settings') || ! Schema::hasTable('material_shipments')) {
            return 0;
        }

        $cohorts = ScheduledCourse::query()
            ->with('setting')
            ->where('activo', 'si')
            ->whereHas('setting', fn ($q) => $q->where('includes_physical_material', true))
            ->get();

        $total = 0;
        foreach ($cohorts as $cohort) {
            $total += $this->provisionForCohort($cohort);
        }

        return $total;
    }
}
