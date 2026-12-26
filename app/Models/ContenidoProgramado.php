<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Programación de disponibilidad de contenido para una cohorte (tabla `contenidos_programados`).
 * Relación principal: scheduledCourse().
 */
class ContenidoProgramado extends Model
{
    protected $table = 'contenidos_programados';

    protected $fillable = [
        'curso_programado_id',
        'contenido',
    ];

    protected $casts = [
        'contenido' => 'array',
    ];

    public function scheduledCourse()
    {
        return $this->belongsTo(ScheduledCourse::class, 'curso_programado_id');
    }
}
