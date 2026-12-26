<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuración logística y de modalidad por defecto a nivel curso base (tabla `course_default_settings`).
 * Relaciones: course(), packagePreset().
 */
class CourseDefaultSetting extends Model
{
    protected $table = 'course_default_settings';

    protected $fillable = [
        'curso_id',
        'default_modality',
        'is_in_review',
        'default_includes_physical_material',
        'default_package_preset_id',
        'allowed_delivery_modes',
        'default_shipping_payment_mode',
        'default_shipping_max_covered_amount',
        'default_physical_material_notes',
    ];

    protected function casts(): array
    {
        return [
            'is_in_review' => 'boolean',
            'default_includes_physical_material' => 'boolean',
            'default_shipping_max_covered_amount' => 'float',
        ];
    }

    public function course()
    {
        return $this->belongsTo(Course::class, 'curso_id');
    }

    public function packagePreset()
    {
        return $this->belongsTo(ShippingPackagePreset::class, 'default_package_preset_id');
    }
}
