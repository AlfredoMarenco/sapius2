<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Concepto/partida de una factura CFDI 4.0 (tabla `sat_invoice_items`).
 * Relación principal: invoice().
 */
class SatInvoiceItem extends Model
{
    protected $table = 'sat_invoice_items';

    protected $fillable = [
        'sat_invoice_id',
        'source_type',
        'source_id',
        'description',
        'product_key',
        'unit_key',
        'quantity',
        'unit_price',
        'total_amount',
        'tax_mode',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'float',
            'total_amount' => 'float',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SatInvoice::class, 'sat_invoice_id');
    }
}
