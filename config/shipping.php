<?php

return [
    'default_provider' => env('SHIPPING_DEFAULT_PROVIDER', 'skydropx'),

    'allowed_carriers' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SHIPPING_ALLOWED_CARRIERS', 'fedex,dhl,estafeta'))
    ))),

    'max_recommended_cost' => (float) env('SHIPPING_MAX_RECOMMENDED_COST', 220.00),

    'max_recommended_days' => (int) env('SHIPPING_MAX_RECOMMENDED_DAYS', 5),

    'reship_markup_percent' => (float) env('SHIPPING_RESHIP_MARKUP_PERCENT', 10.0),

    'webhook_secret' => env('SHIPPING_WEBHOOK_SECRET', ''),

    'origin' => [
        'name' => env('SHIPPING_ORIGIN_NAME', 'Sapius Capacitación'),
        'company' => env('SHIPPING_ORIGIN_COMPANY', 'Sapius'),
        'phone' => env('SHIPPING_ORIGIN_PHONE', ''),
        'email' => env('SHIPPING_ORIGIN_EMAIL', ''),
        'street' => env('SHIPPING_ORIGIN_STREET', ''),
        'ext_number' => env('SHIPPING_ORIGIN_EXT_NUMBER', ''),
        'int_number' => env('SHIPPING_ORIGIN_INT_NUMBER', ''),
        'neighborhood' => env('SHIPPING_ORIGIN_NEIGHBORHOOD', ''),
        'postal_code' => env('SHIPPING_ORIGIN_POSTAL_CODE', ''),
        'city' => env('SHIPPING_ORIGIN_CITY', ''),
        'state' => env('SHIPPING_ORIGIN_STATE', ''),
        'country_code' => env('SHIPPING_ORIGIN_COUNTRY_CODE', 'MX'),
    ],

    'skydropx' => [
        'client_id' => env('SKYDROPX_CLIENT_ID', ''),
        'client_secret' => env('SKYDROPX_CLIENT_SECRET', ''),
        'sandbox' => (bool) env('SKYDROPX_SANDBOX', true),
        'base_url' => env('SKYDROPX_BASE_URL', ''),
        'printing_format' => env('SKYDROPX_PRINTING_FORMAT', 'standard'),
    ],

    'soloenvios' => [
        'client_id' => env('SOLOENVIOS_CLIENT_ID', env('SOLOENVIOS_API_KEY', '')),
        'client_secret' => env('SOLOENVIOS_CLIENT_SECRET', env('SOLOENVIOS_API_SECRET', '')),
        'sandbox' => (bool) env('SOLOENVIOS_SANDBOX', true),
        'base_url' => env('SOLOENVIOS_BASE_URL', ''),
        'printing_format' => env('SOLOENVIOS_PRINTING_FORMAT', 'standard'),
    ],
];
