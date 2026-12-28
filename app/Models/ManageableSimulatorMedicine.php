<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tarjeta administrable de simuladores de Medicina para páginas públicas (tabla `manageable_simulator_medicines`).
 */
class ManageableSimulatorMedicine extends Model
{
    protected $fillable = ['image', 'titulo', 'descripcion', 'type', 'category', 'position'];
}
