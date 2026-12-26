<?php

namespace App\Models\Landing;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de diapositivas/banners de landing (tabla `slides`).
 * Equivalente moderno: App\Models\Slide.
 */
class Slide extends Model
{
    protected $fillable = ['img', 'section'];
}
