<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Archivo de guía PDF asignado a un curso programado (tabla `file_guias`).
 */
class FileGuia extends Model
{
    protected $fillable = ['url', 'curso_programado_id'];
}
