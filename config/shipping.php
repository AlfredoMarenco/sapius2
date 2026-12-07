<?php

return [
    'default_provider' => env('SHIPPING_DEFAULT_PROVIDER', 'skydropx'),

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
    ],

    'soloenvios' => [
        'api_key' => env('SOLOENVIOS_API_KEY', ''),
        'api_secret' => env('SOLOENVIOS_API_SECRET', ''),
        'sandbox' => (bool) env('SOLOENVIOS_SANDBOX', true),
    ],
];
