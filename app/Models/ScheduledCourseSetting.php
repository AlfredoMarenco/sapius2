<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuración de modalidad y envío de material físico por cohorte (tabla `scheduled_course_settings`).
 * Modalidades: synchronous, asynchronous; envío: included, student_pays. Relación: scheduledCourse().
 */
class ScheduledCourseSetting extends Model
{
    public const MODALITY_SYNCHRONOUS = 'synchronous';

    public const MODALITY_ASYNCHRONOUS = 'asynchronous';

    public const SHIPPING_INCLUDED = 'included';

    public const SHIPPING_STUDENT_PAYS = 'student_pays';

    public const SHIPPING_CAPPED = 'capped';

    protected $table = 'scheduled_course_settings';

    protected $fillable = [
        'curso_programado_id',
        'modality',
        'is_in_review',
        'has_zoom_advisories',
        'includes_physical_material',
        'shipping_payment_mode',
        'shipping_max_covered_amount',
        'physical_material_notes',
        'default_package_preset_id',
        'allowed_delivery_modes',
    ];

    protected function casts(): array
    {
        return [
            'is_in_review' => 'boolean',
            'has_zoom_advisories' => 'boolean',
            'includes_physical_material' => 'boolean',
            'shipping_max_covered_amount' => 'float',
        ];
    }

    public function scheduledCourse()
    {
        return $this->belongsTo(ScheduledCourse::class, 'curso_programado_id');
    }
}
