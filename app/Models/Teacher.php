<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Perfil de docente administrable para páginas públicas (tabla `teachers`).
 */
class Teacher extends Model
{
    protected $table = 'teachers';

    protected $fillable = [
        'name',
        'description',
        'img',
        'position',
    ];
}
