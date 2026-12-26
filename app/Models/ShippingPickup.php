<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Recolección programada con paqueterías externas (tabla `shipping_pickups`).
 */
class ShippingPickup extends Model
{
    protected $table = 'shipping_pickups';

    protected $fillable = [
        'provider',
        'carrier',
        'external_pickup_id',
        'scheduled_date',
        'time_window_start',
        'time_window_end',
        'packages_count',
        'total_weight_kg',
        'shipment_ids',
        'status',
        'provider_response',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date:Y-m-d',
            'packages_count' => 'integer',
            'total_weight_kg' => 'float',
            'shipment_ids' => 'array',
            'provider_response' => 'array',
        ];
    }
}
