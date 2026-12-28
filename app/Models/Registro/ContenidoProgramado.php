<?php

namespace App\Models\Registro;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de contenido programado por cohorte (tabla `contenidos_programados`).
 * Usado por Electron/flujos heredados; equivalente moderno: App\Models\ContenidoProgramado.
 */
class ContenidoProgramado extends Model
{
    protected $table = 'contenidos_programados';

    protected $guarded = ['id'];

    protected $casts = [
        'contenido' => 'array',
    ];
}
