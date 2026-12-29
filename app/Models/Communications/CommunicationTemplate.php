<?php

namespace App\Models\Communications;

use App\Services\Communications\CommunicationsStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunicationTemplate extends Model
{
    protected $table = 'communication_templates';

    protected $fillable = [
        'category_id',
        'name',
        'subject',
        'body_html',
        'variables_json',
        'notes',
        'is_active',
        'source_filename',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'variables_json' => 'array',
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function getConnectionName(): string
    {
        app(CommunicationsStorageService::class)->ensureStorageReady();

        return CommunicationsStorageService::CONNECTION_NAME;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CommunicationCategory::class, 'category_id');
    }
}
