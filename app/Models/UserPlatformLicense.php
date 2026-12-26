<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cupos de dispositivos contratados/asignados por alumno y plataforma (tabla `user_platform_licenses`).
 * Incluye banderas `is_demo_unlimited` y `last_self_replace_at`. Relación: user().
 */
class UserPlatformLicense extends Model
{
    protected $table = 'user_platform_licenses';

    protected $fillable = [
        'user_id',
        'platform',
        'base_slots',
        'extra_slots',
        'max_slots',
        'is_demo_unlimited',
        'last_self_replace_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'base_slots' => 'integer',
            'extra_slots' => 'integer',
            'max_slots' => 'integer',
            'is_demo_unlimited' => 'boolean',
            'last_self_replace_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function allowedSlots(): int
    {
        return min((int) $this->max_slots, (int) $this->base_slots + (int) $this->extra_slots);
    }
}
