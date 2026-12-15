<?php

namespace App\Notifications;

use App\Models\SupportTicket;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SupportTicketRepliedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private SupportTicket $ticket,
        private string $replyPreview,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => 'support_ticket',
            'title' => "Respuesta en tu ticket {$this->ticket->folio}",
            'message' => mb_strimwidth($this->replyPreview, 0, 140, '...'),
            'url' => '/alumno/soporte',
            'ticket_id' => $this->ticket->id,
            'folio' => $this->ticket->folio,
        ];
    }
}
