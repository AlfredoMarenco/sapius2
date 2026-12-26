<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Reseña/opinión enviada por un alumno sobre una cohorte (tabla `reviews`, bandera `visible`).
 * Relaciones: user(), scheduledCourse().
 */
class Review extends Model
{
    protected $table = 'reviews';

    protected $fillable = [
        'user_id',
        'name',
        'rating',
        'comment',
        'visible',
        'curso_programado_id',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'visible' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scheduledCourse()
    {
        return $this->belongsTo(ScheduledCourse::class, 'curso_programado_id');
    }
}
