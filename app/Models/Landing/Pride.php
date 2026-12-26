<?php

namespace App\Models\Landing;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de testimonios "Orgullo Sapius" (tabla `prides`).
 * Equivalente moderno: App\Models\Pride.
 */
class Pride extends Model
{
    protected $fillable = ['img', 'name', 'text', 'text2'];
}
