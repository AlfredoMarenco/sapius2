<?php

namespace App\Console\Commands;

use App\Models\MaterialShipment;
use App\Services\Shipping\ShippingManagerService;
use Illuminate\Console\Command;
use Throwable;

class SyncMaterialShipmentsCommand extends Command
{
    protected $signature = 'shipping:sync-tracking';

    protected $description = 'Sincroniza el estado y rastreo de envíos de material didáctico activos.';

    public function handle(ShippingManagerService $manager): int
    {
        $shipments = MaterialShipment::query()
            ->where('delivery_mode', MaterialShipment::MODE_HOME_SHIPPING)
            ->whereIn('status', [
                MaterialShipment::STATUS_LABEL_CREATED,
                MaterialShipment::STATUS_IN_TRANSIT,
            ])
            ->whereNotNull('provider')
            ->where('provider', '!=', 'manual')
            ->get();

        $updated = 0;
        foreach ($shipments as $shipment) {
            try {
                $manager->syncTracking($shipment);
                $updated++;
            } catch (Throwable $e) {
                $this->warn("Error sincronizando envío #{$shipment->id}: {$e->getMessage()}");
            }
        }

        $this->info("Sincronizados {$updated} envíos.");

        return self::SUCCESS;
    }
}
