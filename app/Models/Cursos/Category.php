<?php

namespace App\Models\Cursos;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo legacy de categorías de cursos (tabla `categories`).
 * Usado por flujos heredados; equivalente moderno: App\Models\Category.
 */
class Category extends Model
{
    protected $fillable = ['name', 'slug'];

    protected $appends = ['name_category'];

    public function CursosProgramados()
    {
        return $this->hasMany('App\Models\Registro\CursoProgramado');
    }

    public function getNameCategoryAttribute()
    {
        return $this->attributes['name'];
    }
}
