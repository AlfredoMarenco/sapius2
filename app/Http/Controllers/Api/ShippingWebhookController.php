<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaterialShipment;
use App\Services\Shipping\ShippingManagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ShippingWebhookController extends Controller
{
    public function handle(Request $request, string $provider, ShippingManagerService $manager): JsonResponse
    {
        $expectedSecret = (string) config('shipping.webhook_secret', env('SHIPPING_WEBHOOK_SECRET', ''));
        if ($expectedSecret !== '') {
            $providedSecret = (string) ($request->header('X-Shipping-Webhook-Secret') ?? $request->header('X-Webhook-Secret') ?? '');
            if (! hash_equals($expectedSecret, $providedSecret)) {
                return response()->json(['message' => 'Invalid webhook secret.'], 403);
            }
        }

        $payload = $request->all();

        $externalShipmentId = (string) (
            data_get($payload, 'data.id')
            ?? data_get($payload, 'shipment_id')
            ?? data_get($payload, 'id')
            ?? ''
        );

        $trackingNumber = (string) (
            data_get($payload, 'data.attributes.tracking_number')
            ?? data_get($payload, 'tracking_number')
            ?? ''
        );

        $shipment = MaterialShipment::query()
            ->where('provider', $provider)
            ->when($externalShipmentId !== '', fn ($q) => $q->where('external_shipment_id', $externalShipmentId))
            ->when($externalShipmentId === '' && $trackingNumber !== '', fn ($q) => $q->where('tracking_number', $trackingNumber))
            ->first();

        if (! $shipment) {
            Log::info('Webhook de envío recibido sin coincidencia local', [
                'provider' => $provider,
                'external_shipment_id' => $externalShipmentId,
                'tracking_number' => $trackingNumber,
            ]);

            return response()->json(['ok' => true, 'matched' => false]);
        }

        $manager->syncTracking($shipment);

        return response()->json([
            'ok' => true,
            'matched' => true,
            'shipment_id' => $shipment->id,
        ]);
    }
}
