<?php

namespace App\Models\Cursos;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de curso base (tabla `cursos`, sin MapsLegacyAttributes).
 * Usado por Electron/flujos heredados; equivalente moderno: App\Models\Course.
 */
class Curso extends Model
{
    public function Lecciones()
    {
        return $this->hasMany('App\Models\Cursos\Leccion')->orderBy('posicion', 'asc')->orderBy('id', 'asc');
    }

    public function CursoProgramado()
    {
        return $this->hasMany('App\Models\Registro\CursoProgramado');
    }

    // protected static function boot()
    // {
    //     parent::boot();

    //     static::addGlobalScope('Activos', function (Builder $builder) {
    //         $builder->where('activo', 'si');
    //     });
    // }
}
