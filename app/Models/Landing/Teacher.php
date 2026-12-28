<?php

namespace App\Models\Landing;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de docentes mostrados en landing (tabla `teachers`).
 * Equivalente moderno: App\Models\Teacher.
 */
class Teacher extends Model
{
    protected $fillable = ['img', 'name', 'description'];
}
