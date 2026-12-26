<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Rol del sistema estilo Shinobi (tabla `roles`, soporta `special = 'all-access' | 'no-access'`).
 * Relaciones: permissions(), users().
 */
class Role extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'special'];

    public function permissions()
    {
        return $this->belongsToMany(Permission::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }
}
