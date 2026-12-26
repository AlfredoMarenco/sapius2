<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Bitácora histórica de strikes y desbloqueos de un alumno (tabla `user_strike_histories`).
 * Relación principal: user().
 */
class UserStrikeHistory extends Model
{
    protected $fillable = ['user_id', 'action', 'details'];

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
