<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ShippingAlertNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public array $data) {}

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
            'titulo' => $this->data['titulo'] ?? 'Actualización de tu envío',
            'mensaje' => $this->data['mensaje'] ?? '',
            'tipo' => $this->data['tipo'] ?? 'shipping_alert',
            'shipment_id' => $this->data['shipment_id'] ?? null,
            'url' => $this->data['url'] ?? '/alumno/envios',
        ];
    }
}
