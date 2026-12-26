<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuración de meses sin intereses (OpenPay) por cohorte (tabla `scheduled_course_msi_configs`).
 * Relación principal: scheduledCourse().
 */
class ScheduledCourseMsiConfig extends Model
{
    protected $table = 'scheduled_course_msi_configs';

    protected $fillable = [
        'curso_programado_id',
        'enabled',
        'allowed_months',
        'allow_with_coupons',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'allowed_months' => 'array',
            'allow_with_coupons' => 'boolean',
        ];
    }

    public function scheduledCourse()
    {
        return $this->belongsTo(ScheduledCourse::class, 'curso_programado_id');
    }
}
