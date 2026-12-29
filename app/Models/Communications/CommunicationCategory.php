<?php

namespace App\Models\Communications;

use App\Services\Communications\CommunicationsStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommunicationCategory extends Model
{
    protected $table = 'communication_categories';

    protected $fillable = [
        'name',
        'slug',
        'color',
        'description',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getConnectionName(): string
    {
        app(CommunicationsStorageService::class)->ensureStorageReady();

        return CommunicationsStorageService::CONNECTION_NAME;
    }

    public function templates(): HasMany
    {
        return $this->hasMany(CommunicationTemplate::class, 'category_id');
    }
}
