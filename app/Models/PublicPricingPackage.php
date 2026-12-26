<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Paquete comercial administrable para landings públicas (tabla `public_pricing_packages`).
 */
class PublicPricingPackage extends Model
{
    protected $table = 'public_pricing_packages';

    protected $fillable = [
        'page_scope',
        'section_group',
        'title',
        'ribbon',
        'price',
        'old_price',
        'payment_note',
        'description',
        'features',
        'footnote',
        'cta_label',
        'cta_mode',
        'border_variant',
        'scheduled_course_id',
        'keywords',
        'whatsapp_label',
        'custom_href',
        'position',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'keywords' => 'array',
            'is_active' => 'boolean',
            'position' => 'integer',
            'scheduled_course_id' => 'integer',
        ];
    }
}
