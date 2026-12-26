<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ticket de soporte humano escalado desde el bot o creado por el alumno (tabla `support_tickets`).
 * Relaciones: user(), conversation(), assignedAdmin(), replies().
 */
class SupportTicket extends Model
{
    protected $table = 'support_tickets';

    protected $fillable = [
        'folio',
        'user_id',
        'conversation_id',
        'category',
        'subject',
        'description',
        'status',
        'priority',
        'assigned_admin_id',
        'resolved_at',
        'last_reply_at',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
            'last_reply_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(SupportTicketReply::class, 'ticket_id')->orderBy('id');
    }
}
