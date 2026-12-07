<?php

namespace App\Mail;

use App\Models\MaterialShipment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MaterialShipmentDispatchedEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public MaterialShipment $shipment)
    {
        $this->shipment->loadMissing(['user', 'scheduledCourse.course']);
    }

    public function envelope(): Envelope
    {
        $courseTitle = $this->shipment->scheduledCourse?->course?->titulo ?? 'tu curso';

        return new Envelope(
            subject: "Tu material didáctico está en camino ({$courseTitle}) - Sapius",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.shipping.dispatched',
            with: [
                'shipment' => $this->shipment,
                'studentName' => $this->shipment->user?->nombre_completo ?: $this->shipment->user?->name ?: 'Alumno',
                'courseTitle' => $this->shipment->scheduledCourse?->course?->titulo ?? 'Curso Sapius',
                'carrier' => $this->shipment->carrier ?: 'Paquetería',
                'serviceLevel' => $this->shipment->service_level,
                'trackingNumber' => $this->shipment->tracking_number,
                'trackingUrl' => $this->shipment->tracking_url,
            ],
        );
    }
}
