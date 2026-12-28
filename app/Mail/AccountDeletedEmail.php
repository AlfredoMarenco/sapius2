<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountDeletedEmail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{
     *     nombre: string,
     *     apellido: string,
     *     nombre_completo: string,
     *     username: string,
     *     email: string,
     *     role_label: string,
     *     deleted_data_summary: string,
     *     request_date: ?string
     * }  $snapshot
     */
    public function __construct(
        public array $snapshot,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Confirmación de eliminación de cuenta - SAPIUS',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.users.account_deleted',
            with: [
                'snapshot' => $this->snapshot,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
