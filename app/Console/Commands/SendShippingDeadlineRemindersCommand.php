<?php

namespace App\Console\Commands;

use App\Mail\MaterialDeliveryReminderEmail;
use App\Models\MaterialShipment;
use App\Notifications\ShippingAlertNotification;
use App\Services\MaterialDeliveryProvisionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SendShippingDeadlineRemindersCommand extends Command
{
    protected $signature = 'shipping:send-deadline-reminders';

    protected $description = 'Envía recordatorios automáticos antes de la fecha límite de confirmación de envío.';

    public function handle(): int
    {
        if (! Schema::hasTable('material_shipments') || ! Schema::hasTable('cohort_delivery_rounds')) {
            return self::SUCCESS;
        }

        app(MaterialDeliveryProvisionService::class)->provisionAllPhysicalCohorts();

        $windowEnd = now()->addHours(48)->endOfDay();

        $shipments = MaterialShipment::query()
            ->with(['user', 'scheduledCourse.course', 'deliveryRound'])
            ->where('delivery_mode', '!=', MaterialShipment::MODE_NONE)
            ->whereNull('deadline_reminder_sent_at')
            ->whereNotIn('status', [
                MaterialShipment::STATUS_LABEL_CREATED,
                MaterialShipment::STATUS_IN_TRANSIT,
                MaterialShipment::STATUS_DELIVERED,
                MaterialShipment::STATUS_CANCELLED,
            ])
            ->whereHas('deliveryRound', function ($q) use ($windowEnd) {
                $q->where('is_active', true)
                    ->whereNotNull('confirmation_deadline')
                    ->whereDate('confirmation_deadline', '>=', now()->toDateString())
                    ->whereDate('confirmation_deadline', '<=', $windowEnd->toDateString());
            })
            ->get();

        $sent = 0;
        foreach ($shipments as $shipment) {
            $user = $shipment->user;
            if (! $user) {
                continue;
            }

            $pending = [];
            if ($shipment->status === MaterialShipment::STATUS_PENDING_STUDENT && empty($shipment->address_snapshot)) {
                $pending[] = 'Capturar y confirmar tu dirección de envío (o entrega en universidad).';
            }
            if ($shipment->payment_settled === false) {
                $pending[] = 'Liquidar el 100% del costo de tu curso para liberar tu envío.';
            }
            if (($user->validado ?? 'no') !== 'si' || empty($user->documento_identificacion)) {
                $pending[] = 'Completar tus firmas y documentación oficial en tu expediente.';
            }

            if ($pending === []) {
                continue;
            }

            try {
                if ($user->email) {
                    Mail::to($user->email)->send(new MaterialDeliveryReminderEmail($shipment, $pending));
                }
                $user->notify(new ShippingAlertNotification([
                    'titulo' => 'Recordatorio: fecha límite de envío próxima',
                    'mensaje' => implode(' ', $pending),
                    'tipo' => 'deadline_reminder',
                    'shipment_id' => $shipment->id,
                    'url' => '/alumno/envios',
                ]));
                $shipment->update(['deadline_reminder_sent_at' => now()]);
                $sent++;
            } catch (Throwable $e) {
                Log::warning("Error enviando recordatorio de envío #{$shipment->id}: {$e->getMessage()}");
            }
        }

        $this->info("Recordatorios de fecha límite enviados: {$sent}.");

        return self::SUCCESS;
    }
}
