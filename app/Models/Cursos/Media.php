<?php

namespace App\Models\Cursos;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de archivos multimedia de lección (tabla `media`).
 * Usado por flujos heredados; equivalente moderno: App\Models\Media.
 */
class Media extends Model
{
    protected $table = "media";
}
