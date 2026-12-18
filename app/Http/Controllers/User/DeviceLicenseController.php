<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\DeviceSlotOrder;
use App\Services\DeviceLicenseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Openpay\Data\Openpay;
use Throwable;

class DeviceLicenseController extends Controller
{
    public function index(Request $request, DeviceLicenseService $licenseService)
    {
        $user = $request->user();
        $summary = $licenseService->getStudentSummary($user);

        $orders = Schema::hasTable('device_slot_orders')
            ? DeviceSlotOrder::where('user_id', $user->id)
                ->latest()
                ->take(20)
                ->get()
                ->map(fn (DeviceSlotOrder $order) => [
                    'id' => $order->id,
                    'platform' => $order->platform,
                    'slots_added' => (int) $order->slots_added,
                    'amount' => (float) $order->amount,
                    'currency' => $order->currency,
                    'status' => $order->status,
                    'order_reference' => $order->order_reference,
                    'paid_at' => $order->paid_at?->format('d/m/Y H:i'),
                    'created_at' => $order->created_at?->format('d/m/Y H:i'),
                ])
                ->all()
            : [];

        return Inertia::render('User/Devices/Index', [
            'summary' => $summary,
            'orders' => $orders,
            'openpay' => [
                'merchantId' => (string) config('openpay.merchant_id', ''),
                'publicKey' => (string) config('openpay.public_key', ''),
                'sandbox' => filter_var(config('openpay.sandbox', true), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    public function replace(Request $request, int $device, DeviceLicenseService $licenseService)
    {
        $result = $licenseService->replaceDevice($request->user(), $device);

        if (! $result['success']) {
            return redirect()->back()->with('error', $result['message']);
        }

        return redirect()->back()->with('success', $result['message']);
    }

    public function purchaseSlot(Request $request, DeviceLicenseService $licenseService)
    {
        $validated = $request->validate([
            'target' => ['required', 'string', 'in:windows,android,bundle'],
            'token_id' => ['required', 'string'],
            'device_session_id' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! $licenseService->hasTables() || ! Schema::hasTable('device_slot_orders')) {
            return redirect()->back()->withErrors(['payment' => 'El sistema de licencias aún no está migrado en este entorno.']);
        }

        $summary = $licenseService->getStudentSummary($user);
        if (! $summary['has_license']) {
            return redirect()->back()->withErrors(['payment' => 'Necesitas al menos un curso aprobado para adquirir cupos adicionales.']);
        }

        $target = $validated['target'];
        $canBuy = match ($target) {
            'windows' => (bool) ($summary['platforms']['windows']['can_buy_extra'] ?? false),
            'android' => (bool) ($summary['platforms']['android']['can_buy_extra'] ?? false),
            'bundle' => (bool) ($summary['platforms']['windows']['can_buy_extra'] ?? false)
                && (bool) ($summary['platforms']['android']['can_buy_extra'] ?? false),
            default => false,
        };

        if (! $canBuy) {
            return redirect()->back()->withErrors(['payment' => 'Ya alcanzaste el límite máximo de dispositivos permitidos para esta opción.']);
        }

        // Never trust client-sent price: resolve strictly server-side.
        $amount = $licenseService->getAddonPrice($target);
        if ($amount === null || $amount <= 0) {
            return redirect()->back()->withErrors(['payment' => 'El precio de este complemento no está configurado correctamente.']);
        }

        $description = match ($target) {
            'windows' => 'Licencia adicional +1 equipo Windows (Sapius)',
            'android' => 'Licencia adicional +1 dispositivo Android (Sapius)',
            'bundle' => 'Pack Multi-Dispositivo +1 Windows +1 Android (Sapius)',
        };

        $orderReference = 'DEV-'.strtoupper(substr($target, 0, 3)).'-'.$user->id.'-'.time().'-'.Str::upper(Str::random(4));
        $order = DeviceSlotOrder::create([
            'user_id' => $user->id,
            'platform' => $target,
            'slots_added' => 1,
            'amount' => $amount,
            'currency' => (string) config('openpay.currency', 'MXN'),
            'status' => DeviceSlotOrder::STATUS_PENDING,
            'order_reference' => $orderReference,
            'metadata' => [
                'description' => $description,
            ],
        ]);

        try {
            $merchantId = (string) config('openpay.merchant_id', '');
            $privateKey = (string) config('openpay.private_key', '');
            $sandbox = filter_var(config('openpay.sandbox', true), FILTER_VALIDATE_BOOLEAN);

            $openpay = Openpay::getInstance(
                $merchantId,
                $privateKey,
                (string) (config('openpay.country', 'MX') ?: 'MX'),
                $request->ip() ?: '127.0.0.1'
            );
            Openpay::setProductionMode(! $sandbox);

            $charge = $openpay->charges->create([
                'method' => 'card',
                'source_id' => $validated['token_id'],
                'amount' => $amount,
                'currency' => config('openpay.currency', 'MXN'),
                'description' => $description,
                'device_session_id' => $validated['device_session_id'],
                'order_id' => $orderReference,
                'redirect_url' => route('alumno.dispositivos.payment.callback'),
                'use_3d_secure' => 'true',
                'customer' => [
                    'name' => $user->nombre_completo ?: $user->name ?: 'Estudiante',
                    'email' => $user->email,
                ],
            ]);

            $order->openpay_charge_id = $charge->id ?? null;
            $order->save();

            if (! empty($charge->payment_method->url)) {
                session([
                    'device_openpay_charge_id' => $charge->id,
                    'device_openpay_order_id' => $order->id,
                ]);

                return Inertia::location($charge->payment_method->url);
            }

            if (($charge->status ?? null) === 'completed') {
                $this->completeOrderIdempotently($order, $licenseService, (string) ($charge->id ?? ''));

                return redirect()->back()->with('success', '¡Cupo adicional activado! Ya puedes vincular tu nuevo dispositivo.');
            }

            $order->update(['status' => DeviceSlotOrder::STATUS_FAILED]);

            return redirect()->back()->withErrors(['payment' => 'El pago no pudo ser completado.']);
        } catch (Throwable $e) {
            $order->update(['status' => DeviceSlotOrder::STATUS_FAILED]);
            Log::error("Error procesando compra de cupo de dispositivo #{$order->id}: {$e->getMessage()}");

            return redirect()->back()->withErrors(['payment' => 'Error procesando el pago: '.$e->getMessage()]);
        }
    }

    public function paymentCallback(Request $request, DeviceLicenseService $licenseService)
    {
        $chargeId = (string) $request->query('id', '');
        $sessionChargeId = (string) session('device_openpay_charge_id', '');
        $orderId = (int) session('device_openpay_order_id', 0);

        if ($chargeId === '' || $sessionChargeId === '' || ! hash_equals($sessionChargeId, $chargeId) || $orderId <= 0) {
            return redirect()->route('alumno.dispositivos.index')->with('error', 'No se pudo validar el pago del cupo adicional.');
        }

        $order = DeviceSlotOrder::where('id', $orderId)->where('user_id', Auth::id())->first();
        if (! $order) {
            return redirect()->route('alumno.dispositivos.index')->with('error', 'Orden no encontrada.');
        }

        try {
            $sandbox = filter_var(config('openpay.sandbox', true), FILTER_VALIDATE_BOOLEAN);
            $openpay = Openpay::getInstance(
                (string) config('openpay.merchant_id'),
                (string) config('openpay.private_key'),
                (string) (config('openpay.country', 'MX') ?: 'MX'),
                $request->ip() ?: '127.0.0.1'
            );
            Openpay::setProductionMode(! $sandbox);

            $charge = $openpay->charges->get($sessionChargeId);
            if (($charge->status ?? null) === 'completed') {
                $this->completeOrderIdempotently($order, $licenseService, (string) ($charge->id ?? $sessionChargeId));
                session()->forget(['device_openpay_charge_id', 'device_openpay_order_id']);

                return redirect()->route('alumno.dispositivos.index')->with('success', '¡Pago confirmado! Tu cupo adicional ya está activo.');
            }
        } catch (Throwable $e) {
            Log::error("Error en callback OpenPay de licencia #{$orderId}: {$e->getMessage()}");
        }

        return redirect()->route('alumno.dispositivos.index')->with('error', 'El pago no fue completado.');
    }

    private function completeOrderIdempotently(DeviceSlotOrder $order, DeviceLicenseService $licenseService, string $chargeId): void
    {
        DB::transaction(function () use ($order, $licenseService, $chargeId): void {
            $locked = DeviceSlotOrder::where('id', $order->id)->lockForUpdate()->first();
            if (! $locked || $locked->status === DeviceSlotOrder::STATUS_COMPLETED) {
                return;
            }

            $locked->forceFill([
                'status' => DeviceSlotOrder::STATUS_COMPLETED,
                'openpay_charge_id' => $chargeId !== '' ? $chargeId : $locked->openpay_charge_id,
                'paid_at' => now(),
            ])->save();

            $user = $locked->user;
            if ($user) {
                $licenseService->grantExtraSlot($user, $locked->platform, (int) $locked->slots_added);
            }
        });
    }
}
