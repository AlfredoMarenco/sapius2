<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Caso de éxito publicado en la sección "Orgullo Sapius" (tabla `prides`).
 */
class Pride extends Model
{
    protected $table = 'prides';

    protected $fillable = [
        'img',
        'name',
        'text',
        'text2',
        'position',
    ];
}
