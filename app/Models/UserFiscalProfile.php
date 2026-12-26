<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datos fiscales (RFC, régimen, CP, uso CFDI) de un alumno para facturación SAT (tabla `user_fiscal_profiles`).
 * Relación principal: user().
 */
class UserFiscalProfile extends Model
{
    protected $table = 'user_fiscal_profiles';

    protected $fillable = [
        'user_id',
        'person_type',
        'rfc',
        'legal_name',
        'tax_regime',
        'postal_code',
        'default_cfdi_use',
        'default_payment_form',
        'billing_email',
        'constancia_pdf_path',
        'constancia_uploaded_at',
    ];

    protected function casts(): array
    {
        return [
            'constancia_uploaded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
