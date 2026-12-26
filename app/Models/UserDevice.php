<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dispositivo autorizado/pendiente/revocado vinculado a un alumno (tabla `user_devices`).
 * Estados: active, revoked, pending. Relación principal: user().
 */
class UserDevice extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_PENDING = 'pending';

    protected $table = 'user_devices';

    protected $fillable = [
        'user_id',
        'platform',
        'device_identifier',
        'device_name',
        'app_version',
        'status',
        'last_active_at',
        'last_ip',
        'revoked_at',
        'revoked_reason',
    ];

    protected function casts(): array
    {
        return [
            'last_active_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
