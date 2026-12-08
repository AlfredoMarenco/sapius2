<?php

namespace App\Mail;

use App\Models\MaterialShipment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MaterialShipmentAlertEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public MaterialShipment $shipment,
        public string $alertType = 'delivery_attempt',
        public string $alertSummary = ''
    ) {
        $this->shipment->loadMissing(['user', 'scheduledCourse.course']);
    }

    public function envelope(): Envelope
    {
        $subject = $this->alertType === 'returned'
            ? 'Tu paquete regresó al remitente en Mérida - Sapius'
            : 'Aviso importante sobre la entrega de tu material didáctico - Sapius';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.shipping.alert',
            with: [
                'studentName' => $this->shipment->user?->nombre_completo ?: $this->shipment->user?->name ?: 'Alumno',
                'courseTitle' => $this->shipment->scheduledCourse?->course?->titulo ?? 'Curso Sapius',
                'carrier' => $this->shipment->carrier ?: 'Paquetería',
                'trackingNumber' => $this->shipment->tracking_number,
                'trackingUrl' => $this->shipment->tracking_url,
                'alertType' => $this->alertType,
                'alertSummary' => $this->alertSummary,
                'portalUrl' => url('/alumno/envios'),
            ],
        );
    }
}
