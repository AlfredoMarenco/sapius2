<?php

namespace App\Models\Cursos;

use App\Concerns\FormatsLessonTitle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de módulos y lecciones sin global scope (tabla compartida `lecciones`).
 * Usado por Electron/relaciones heredadas; equivalentes modernos: App\Models\Module y App\Models\Lesson.
 */
class Leccion extends Model
{
    use FormatsLessonTitle;

    protected $table = 'lecciones';

    public function Pruebas()
    {
        return $this->hasMany('App\Models\Cursos\Prueba');
    }

    public function Medias()
    {
        return $this->hasMany('App\Models\Cursos\Media');
    }

    public function materialPdfs()
    {
        return $this->hasMany('App\Models\Cursos\MaterialPdf', 'leccion_id');
    }

    public function Curso()
    {
        return $this->belongsTo('App\Models\Cursos\Curso');
    }

    public function Clases()
    {
        return $this->hasMany('App\Models\Cursos\Leccion', 'leccion_id')->orderBy('posicion', 'asc')->orderBy('id', 'asc');
    }

    public function userProgress()
    {
        return $this->belongsToMany('App\User', 'leccion_user', 'leccion_id', 'user_id')
            ->withPivot('curso_programado_id', 'completed_at')
            ->withTimestamps();
    }

    // protected static function boot()
    // {
    //     parent::boot();

    //     static::addGlobalScope('Activos', function (Builder $builder) {
    //         $builder->where('activo', 'si');
    //     });
    // }
}
