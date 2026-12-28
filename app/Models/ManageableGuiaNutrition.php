<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tarjeta administrable de guías de Nutrición para páginas públicas (tabla `manageable_guia_nutritions`).
 */
class ManageableGuiaNutrition extends Model
{
    protected $fillable = ['image', 'titulo', 'descripcion', 'type', 'category', 'position'];
}
