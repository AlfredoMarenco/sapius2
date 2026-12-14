<?php

namespace App\Support;

use Illuminate\Notifications\DatabaseNotification;

class NotificationFormatter
{
    /**
     * Normaliza el payload `data` de una notificación de Laravel para que tanto Web
     * como Sapius Desktop siempre reciban `title`, `message`, `category` y metadatos.
     *
     * @return array<string, mixed>
     */
    public static function format(DatabaseNotification $notif): array
    {
        $rawData = $notif->data;
        if (is_string($rawData)) {
            $decoded = json_decode($rawData, true);
            $rawData = is_array($decoded) ? $decoded : [];
        } elseif (! is_array($rawData)) {
            $rawData = (array) $rawData;
        }

        $type = (string) $notif->type;
        $data = $rawData;

        if ($type === 'App\\Notifications\\OverdueLessonNotification' || (isset($rawData['modulo']) && isset($rawData['fecha_final']) && empty($rawData['mensaje']) && empty($rawData['message']))) {
            $titulo = trim((string) ($rawData['titulo'] ?? 'Actividad pendiente'));
            $modulo = trim((string) ($rawData['modulo'] ?? ''));
            $fechaFinal = trim((string) ($rawData['fecha_final'] ?? ''));

            $parts = [];
            if ($titulo !== '') {
                $parts[] = $titulo;
            }
            if ($modulo !== '') {
                $parts[] = "Módulo: {$modulo}";
            }
            if ($fechaFinal !== '') {
                $parts[] = "Fecha límite: {$fechaFinal}";
            }

            $data['category'] = $rawData['category'] ?? 'overdue_lesson';
            $data['title'] = $rawData['title'] ?? 'Actividad pendiente por vencer';
            $data['message'] = $rawData['message'] ?? (count($parts) > 0 ? implode(' · ', $parts) : 'Tienes una actividad próxima a vencer.');

            if (empty($data['url']) && ! empty($rawData['leccion_id']) && ! empty($rawData['curso_programado_id'])) {
                $data['url'] = "/alumno/modulo/{$rawData['leccion_id']}/{$rawData['curso_programado_id']}";
            }
        } elseif ($type === 'App\\Notifications\\ShippingAlertNotification' || isset($rawData['mensaje']) || ($rawData['tipo'] ?? '') === 'shipping_alert') {
            $data['category'] = $rawData['category'] ?? ($rawData['tipo'] ?? 'shipping_alert');
            $data['title'] = $rawData['title'] ?? ($rawData['titulo'] ?? 'Actualización de tu envío');
            $data['message'] = $rawData['message'] ?? ($rawData['mensaje'] ?? ($rawData['description'] ?? 'Tienes una actualización en tu envío de materiales.'));
            $data['url'] = $rawData['url'] ?? '/alumno/envios';
        } else {
            $data['category'] = $rawData['category'] ?? ($rawData['tipo'] ?? 'general');
            $data['title'] = $rawData['title'] ?? ($rawData['titulo'] ?? ($rawData['subject'] ?? 'Aviso de Sapius'));
            $data['message'] = $rawData['message']
                ?? ($rawData['mensaje']
                ?? ($rawData['body']
                ?? ($rawData['description']
                ?? ($rawData['titulo']
                ?? 'Tienes una nueva notificación en tu plataforma.'))));
        }

        return [
            'id' => $notif->id,
            'type' => $notif->type,
            'data' => $data,
            'read_at' => $notif->read_at,
            'created_at' => $notif->created_at?->toIso8601String(),
        ];
    }
}
