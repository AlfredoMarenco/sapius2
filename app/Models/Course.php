<?php

namespace App\Models;

use App\Concerns\MapsLegacyAttributes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Curso base o plantilla académica (tabla legacy `cursos`, usa MapsLegacyAttributes).
 * Traduce title->titulo, description->descripcion, image->imagen, is_active->activo ('si'/'no').
 * Relaciones: user(), modules(), scheduledCourses(), defaultSetting().
 */
#[Fillable(['user_id', 'title', 'slug', 'description', 'image', 'is_active'])]
class Course extends Model
{
    use MapsLegacyAttributes;

    protected $table = 'cursos';

    protected $legacyMapping = [
        'title' => 'titulo',
        'description' => 'descripcion',
        'image' => 'imagen',
        'is_active' => 'activo',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function category()
    {
        return $this->hasOneThrough(
            Category::class,
            ScheduledCourse::class,
            'curso_id',
            'id',
            'id',
            'category_id'
        );
    }

    public function modules()
    {
        return $this->hasMany(Module::class, 'curso_id')->orderBy('posicion', 'asc')->orderBy('id', 'asc');
    }

    public function scheduledCourses()
    {
        return $this->hasMany(ScheduledCourse::class, 'curso_id');
    }

    public function defaultSetting()
    {
        return $this->hasOne(CourseDefaultSetting::class, 'curso_id');
    }

    public function isInReview(): bool
    {
        if (! Schema::hasTable('course_default_settings') || ! Schema::hasColumn('course_default_settings', 'is_in_review')) {
            return false;
        }

        $setting = $this->relationLoaded('defaultSetting')
            ? $this->getRelation('defaultSetting')
            : $this->defaultSetting()->first();

        return (bool) ($setting?->is_in_review ?? false);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        $query->where('activo', 'si');

        if (Schema::hasTable('course_default_settings') && Schema::hasColumn('course_default_settings', 'is_in_review')) {
            $query->whereDoesntHave('defaultSetting', fn (Builder $q) => $q->where('is_in_review', true));
        }

        return $query;
    }
}
