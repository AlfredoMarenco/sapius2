<?php

namespace App\Models;

use App\Concerns\MapsLegacyAttributes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Cohorte o grupo programado vendible de un curso (tabla legacy `cursos_programados`, usa MapsLegacyAttributes).
 * Traduce course_id->curso_id, instructor_id->user_id, start_date->fecha_inicio, end_date->fecha_fin, price->precio, internal_id->identificador.
 * Relaciones: course(), category(), instructor(), enrollments(), students(), zoomClasses(), msiConfig(), setting(), fileGuia(), deliveryRounds().
 */
#[Fillable(['course_id', 'category_id', 'instructor_id', 'start_date', 'end_date', 'fecha_inicio_venta', 'fecha_fin_venta', 'price', 'internal_id', 'is_active'])]
class ScheduledCourse extends Model
{
    use MapsLegacyAttributes;

    protected $table = 'cursos_programados';

    protected $legacyMapping = [
        'course_id' => 'curso_id',
        'instructor_id' => 'user_id',
        'start_date' => 'fecha_inicio',
        'end_date' => 'fecha_fin',
        'price' => 'precio',
        'internal_id' => 'identificador',
        'is_active' => 'activo',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'fecha_inicio' => 'datetime',
            'fecha_fin' => 'datetime',
            'fecha_inicio_venta' => 'datetime',
            'fecha_fin_venta' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function course()
    {
        return $this->belongsTo(Course::class, 'curso_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function instructor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'curso_programado_id');
    }

    public function students()
    {
        return $this->belongsToMany(User::class, 'inscripciones', 'curso_programado_id', 'user_id')
            ->withPivot('id', 'aceptado', 'created_at');
    }

    public function zoomClasses()
    {
        return $this->hasMany(ZoomClass::class, 'curso_programado_id')->orderBy('scheduled_at', 'asc');
    }

    public function msiConfig()
    {
        return $this->hasOne(ScheduledCourseMsiConfig::class, 'curso_programado_id');
    }

    public function setting()
    {
        return $this->hasOne(ScheduledCourseSetting::class, 'curso_programado_id');
    }

    public function fileGuia()
    {
        return $this->hasOne(FileGuia::class, 'curso_programado_id');
    }

    /**
     * @return array{
     *     modality: string,
     *     is_asynchronous: bool,
     *     has_zoom_advisories: bool,
     *     includes_physical_material: bool,
     *     shipping_payment_mode: string,
     *     shipping_max_covered_amount: ?float,
     *     physical_material_notes: ?string
     * }
     */
    public function resolvedSetting(): array
    {
        $setting = null;

        if ($this->relationLoaded('setting')) {
            $setting = $this->getRelation('setting');
        } elseif (Schema::hasTable('scheduled_course_settings')) {
            $setting = $this->setting()->first();
            $this->setRelation('setting', $setting);
        }

        $modality = $setting?->modality ?: ScheduledCourseSetting::MODALITY_SYNCHRONOUS;
        $isAsynchronous = $modality === ScheduledCourseSetting::MODALITY_ASYNCHRONOUS;
        $hasZoom = $isAsynchronous ? false : (bool) ($setting?->has_zoom_advisories ?? true);

        return [
            'modality' => $modality,
            'is_in_review' => $this->resolveIsInReview($setting),
            'is_asynchronous' => $isAsynchronous,
            'has_zoom_advisories' => $hasZoom,
            'includes_physical_material' => (bool) ($setting?->includes_physical_material ?? false),
            'shipping_payment_mode' => $setting?->shipping_payment_mode ?: ScheduledCourseSetting::SHIPPING_INCLUDED,
            'shipping_max_covered_amount' => $setting?->shipping_max_covered_amount !== null
                ? (float) $setting->shipping_max_covered_amount
                : null,
            'physical_material_notes' => $setting?->physical_material_notes,
        ];
    }

    protected function resolveIsInReview(?ScheduledCourseSetting $setting): bool
    {
        if ($setting && Schema::hasColumn('scheduled_course_settings', 'is_in_review') && (bool) $setting->is_in_review) {
            return true;
        }

        $course = $this->relationLoaded('course')
            ? $this->getRelation('course')
            : $this->course()->first();

        return $course ? $course->isInReview() : false;
    }

    public function isInReview(): bool
    {
        return $this->resolvedSetting()['is_in_review'];
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        $query->where('activo', 'si')
            ->whereHas('course', fn (Builder $cq) => $cq->publiclyVisible());

        if (Schema::hasTable('scheduled_course_settings') && Schema::hasColumn('scheduled_course_settings', 'is_in_review')) {
            $query->whereDoesntHave('setting', fn (Builder $sq) => $sq->where('is_in_review', true));
        }

        return $query;
    }

    public function isAsynchronous(): bool
    {
        return $this->resolvedSetting()['is_asynchronous'];
    }

    public function hasZoomAdvisories(): bool
    {
        return $this->resolvedSetting()['has_zoom_advisories'];
    }

    public function includesPhysicalMaterial(): bool
    {
        return $this->resolvedSetting()['includes_physical_material'];
    }

    public function deliveryRounds()
    {
        return $this->hasMany(CohortDeliveryRound::class, 'curso_programado_id')->orderBy('round_number');
    }
}
