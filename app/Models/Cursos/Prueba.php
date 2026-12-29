<?php

namespace App\Models\Cursos;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de pruebas y simuladores (tabla `pruebas`).
 * Usado por Electron/flujos heredados; equivalente moderno: App\Models\Quiz.
 */
class Prueba extends Model
{
    protected $casts = [
        'prevent_backtrack' => 'boolean',
        'shuffle_questions' => 'boolean',
        'shuffle_answers' => 'boolean',
    ];

    public function Preguntas()
    {
        return $this->hasMany('App\Models\Cursos\Pregunta');
    }

    public function Leccion()
    {
        return $this->belongsTo('App\Models\Cursos\Leccion');
    }

    public function Examenes()
    {
        return $this->hasMany('App\Models\Evaluacion\Examen');
    }
}
