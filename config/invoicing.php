<?php

return [
    'enabled' => filter_var(env('INVOICING_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'provider' => 'facturapi',

    'facturapi' => [
        'api_key' => env('FACTURAPI_API_KEY', ''),
        'base_url' => rtrim((string) env('FACTURAPI_BASE_URL', 'https://www.facturapi.io/v2'), '/'),
        'timeout' => (int) env('FACTURAPI_TIMEOUT', 25),
    ],

    'defaults' => [
        'product_key' => env('INVOICING_DEFAULT_PRODUCT_KEY', '86101700'),
        'shipping_product_key' => env('INVOICING_SHIPPING_PRODUCT_KEY', '78102200'),
        'unit_key' => env('INVOICING_DEFAULT_UNIT_KEY', 'E48'),
        'unit_name' => env('INVOICING_DEFAULT_UNIT_NAME', 'Servicio'),
        'tax_mode' => env('INVOICING_DEFAULT_TAX_MODE', 'iva_16'),
        'currency' => 'MXN',
        'payment_method' => 'PUE',
    ],

    'student_same_month_only' => filter_var(env('INVOICING_STUDENT_SAME_MONTH_ONLY', true), FILTER_VALIDATE_BOOLEAN),
];
