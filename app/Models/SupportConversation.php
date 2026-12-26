<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hilo de conversación entre un alumno y el bot de soporte (tabla `support_conversations`).
 * Relaciones: user(), messages(), tickets().
 */
class SupportConversation extends Model
{
    protected $table = 'support_conversations';

    protected $fillable = [
        'user_id',
        'title',
        'status',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'conversation_id')->orderBy('id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'conversation_id');
    }
}
