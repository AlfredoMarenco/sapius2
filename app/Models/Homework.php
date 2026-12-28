<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registro de entrega de tarea por alumno y lección (tabla legacy `homework`, incluye bandera `is_late`).
 * Relaciones: lesson(), user().
 */
class Homework extends Model
{
    protected $table = 'homework';

    protected $fillable = [
        'leccion_id',
        'is_late',
        'user_id',
        'file_path',
        'score',
        'teacher_feedback',
        'graded_at',
        'graded_by',
    ];

    protected function casts(): array
    {
        return [
            'is_late' => 'boolean',
            'score' => 'float',
            'graded_at' => 'datetime',
        ];
    }

    public function lesson()
    {
        return $this->belongsTo(Lesson::class, 'leccion_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
