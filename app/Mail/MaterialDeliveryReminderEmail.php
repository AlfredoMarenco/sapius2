<?php

namespace App\Mail;

use App\Models\MaterialShipment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MaterialDeliveryReminderEmail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, string>  $pendingItems
     */
    public function __construct(
        public MaterialShipment $shipment,
        public array $pendingItems = []
    ) {
        $this->shipment->loadMissing(['user', 'scheduledCourse.course', 'deliveryRound']);
    }

    public function envelope(): Envelope
    {
        $courseTitle = $this->shipment->scheduledCourse?->course?->titulo ?? 'tu curso';

        return new Envelope(
            subject: "Recordatorio antes de la fecha límite de envío ({$courseTitle}) - Sapius",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.shipping.reminder',
            with: [
                'studentName' => $this->shipment->user?->nombre_completo ?: $this->shipment->user?->name ?: 'Alumno',
                'courseTitle' => $this->shipment->scheduledCourse?->course?->titulo ?? 'Curso Sapius',
                'deadline' => $this->shipment->deliveryRound?->confirmation_deadline?->format('d/m/Y'),
                'pendingItems' => $this->pendingItems,
                'portalUrl' => url('/alumno/envios'),
            ],
        );
    }
}
