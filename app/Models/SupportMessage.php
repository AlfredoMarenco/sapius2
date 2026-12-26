<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensaje individual en un hilo del bot de soporte, con proveedor (`ollama`, `gemini`, `local_kb`, `guardrail`) (tabla `support_messages`).
 * Relaciones: conversation(), sender().
 */
class SupportMessage extends Model
{
    protected $table = 'support_messages';

    protected $fillable = [
        'conversation_id',
        'sender_type',
        'sender_user_id',
        'content',
        'provider',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
