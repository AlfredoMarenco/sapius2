<?php

namespace App\Models\Cursos;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de opciones de respuesta (tabla `respuestas`; oculta `correcto` al serializar).
 * Usado por Electron/flujos heredados; equivalente moderno: App\Models\Answer.
 */
class Respuesta extends Model
{
    protected $hidden = ['correcto'];

    public function Pregunta()
    {
        return $this->belongsTo('App\Models\Cursos\Pregunta');
    }
}
