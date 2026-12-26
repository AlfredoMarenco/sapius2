<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Dirección postal de entrega registrada por un alumno (tabla `student_shipping_addresses`).
 * Relación principal: user().
 */
class StudentShippingAddress extends Model
{
    protected $table = 'student_shipping_addresses';

    protected $fillable = [
        'user_id',
        'recipient_name',
        'phone',
        'email',
        'street',
        'ext_number',
        'int_number',
        'neighborhood',
        'postal_code',
        'city',
        'state',
        'country_code',
        'references',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
