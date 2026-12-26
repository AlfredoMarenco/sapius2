<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Diapositiva/banner administrable del sitio público (tabla `slides`).
 */
class Slide extends Model
{
    protected $table = 'slides';

    protected $fillable = [
        'img',
        'section',
        'position',
    ];
}
