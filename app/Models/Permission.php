<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Permiso del sistema de roles estilo Shinobi (tabla `permissions`, usado por HasShinobiRoles).
 * Relaciones: roles(), users().
 */
class Permission extends Model
{
    protected $fillable = ['name', 'slug', 'description'];

    public function roles()
    {
        return $this->belongsToMany(Role::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }
}
