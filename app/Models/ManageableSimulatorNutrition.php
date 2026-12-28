<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tarjeta administrable de simuladores de Nutrición para páginas públicas (tabla `manageable_simulator_nutritions`).
 */
class ManageableSimulatorNutrition extends Model
{
    protected $fillable = ['image', 'titulo', 'descripcion', 'type', 'category', 'position'];
}
