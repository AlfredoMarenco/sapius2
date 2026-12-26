<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ronda o bloque de entrega/envío de material físico por cohorte (tabla `cohort_delivery_rounds`).
 * Relaciones: scheduledCourse(), packagePreset(), shipments().
 */
class CohortDeliveryRound extends Model
{
    protected $table = 'cohort_delivery_rounds';

    protected $fillable = [
        'curso_programado_id',
        'round_number',
        'title',
        'package_preset_id',
        'confirmation_deadline',
        'planned_shipping_date',
        'tracking_available_date',
        'auto_pickup_date',
        'planned_classroom_date',
        'classroom_time_window',
        'classroom_location',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'round_number' => 'integer',
            'confirmation_deadline' => 'date:Y-m-d',
            'planned_shipping_date' => 'date:Y-m-d',
            'tracking_available_date' => 'date:Y-m-d',
            'auto_pickup_date' => 'date:Y-m-d',
            'planned_classroom_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function scheduledCourse()
    {
        return $this->belongsTo(ScheduledCourse::class, 'curso_programado_id');
    }

    public function packagePreset()
    {
        return $this->belongsTo(ShippingPackagePreset::class, 'package_preset_id');
    }

    public function shipments()
    {
        return $this->hasMany(MaterialShipment::class, 'delivery_round_id');
    }
}
