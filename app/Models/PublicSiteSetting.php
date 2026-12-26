<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuración dinámica del sitio público agrupada por `group_key` (tabla `public_site_settings`).
 */
class PublicSiteSetting extends Model
{
    protected $table = 'public_site_settings';

    protected $fillable = [
        'group_key',
        'payload',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
