<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Comprobante fiscal CFDI 4.0 emitido vía Facturapi (tabla `sat_invoices`).
 * Estados: valid, canceled; soporta emisión individual o global. Relaciones: user(), issuedBy(), items().
 */
class SatInvoice extends Model
{
    public const STATUS_VALID = 'valid';

    public const STATUS_CANCELED = 'canceled';

    public const SCOPE_INDIVIDUAL = 'individual';

    public const SCOPE_MANUAL = 'manual';

    public const SCOPE_GLOBAL = 'global';

    protected $table = 'sat_invoices';

    protected $fillable = [
        'user_id',
        'issued_by_user_id',
        'invoice_scope',
        'source_type',
        'source_id',
        'provider',
        'is_live',
        'facturapi_invoice_id',
        'uuid',
        'series',
        'folio_number',
        'status',
        'cancellation_status',
        'cancellation_motive',
        'substitution_uuid',
        'receiver_rfc',
        'receiver_legal_name',
        'receiver_tax_regime',
        'receiver_postal_code',
        'cfdi_use',
        'payment_form',
        'payment_method',
        'currency',
        'subtotal',
        'tax_amount',
        'total',
        'tax_mode',
        'concept_description',
        'product_key',
        'global_periodicity',
        'global_month',
        'global_year',
        'pdf_local_path',
        'xml_local_path',
        'raw_response',
        'stamped_at',
        'canceled_at',
    ];

    protected function casts(): array
    {
        return [
            'is_live' => 'boolean',
            'subtotal' => 'float',
            'tax_amount' => 'float',
            'total' => 'float',
            'global_year' => 'integer',
            'raw_response' => 'array',
            'stamped_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SatInvoiceItem::class, 'sat_invoice_id');
    }
}
