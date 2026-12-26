<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Postulación enviada desde el formulario público de "Orgullo Sapius" pendiente de revisión (tabla `public_pride_submissions`).
 */
class PublicPrideSubmission extends Model
{
    protected $table = 'public_pride_submissions';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'headline',
        'testimonial',
        'rating',
        'img',
        'status',
        'approved_pride_id',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'approved_pride_id' => 'integer',
        ];
    }
}
