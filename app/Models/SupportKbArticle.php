<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportKbArticle extends Model
{
    protected $table = 'support_kb_articles';

    protected $fillable = [
        'slug',
        'category',
        'title',
        'keywords',
        'content',
        'action_label',
        'action_url',
        'is_active',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }
}
