<?php

namespace App\Models\Evaluacion;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de intentos de examen (tabla `examenes`).
 * Usado por Electron/flujos heredados; equivalente moderno: App\Models\Exam.
 */
class Examen extends Model
{
    protected $table = 'examenes';

    protected $casts = [
        'eventos' => 'array',
        'current_group_index' => 'integer',
    ];

    public function Prueba()
    {
        return $this->belongsTo('App\Models\Cursos\Prueba');
    }

    public function Inscripcion()
    {
        return $this->belongsTo('App\Models\Registro\Inscripcion');
    }
}
