<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Orden de compra de cupos adicionales de dispositivos por plataforma vía OpenPay (tabla `device_slot_orders`).
 * Estados: pending, completed, failed. Relación: user().
 */
class DeviceSlotOrder extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $table = 'device_slot_orders';

    protected $fillable = [
        'user_id',
        'platform',
        'slots_added',
        'amount',
        'currency',
        'status',
        'openpay_charge_id',
        'order_reference',
        'paid_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'slots_added' => 'integer',
            'amount' => 'float',
            'paid_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
