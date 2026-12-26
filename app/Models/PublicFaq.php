<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pregunta frecuente administrable del sitio público (tabla `public_faqs`).
 */
class PublicFaq extends Model
{
    protected $table = 'public_faqs';

    protected $fillable = [
        'group_key',
        'category_key',
        'category_title',
        'question',
        'answer',
        'is_featured',
        'position',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }
}
