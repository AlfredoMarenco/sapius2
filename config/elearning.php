<?php

return [
    'captcha_data_sitekey' => env('CAPTCHA_DATA_SITEKEY'),
    'captcha_secret_key' => env('CAPTCHA_SECRET_KEY'),
    'support_whatsapp' => env('SUPPORT_WHATSAPP', '529992988744'),
    'unlock_whatsapp' => env('UNLOCK_WHATSAPP', '529993648594'),
    'qa_bot_enabled' => filter_var(env('QA_BOT_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'qa_bot_allowed_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('QA_BOT_ALLOWED_EMAILS', ''))
    ))),
    'enforce_single_session' => filter_var(env('ENFORCE_SINGLE_SESSION', true), FILTER_VALIDATE_BOOLEAN),
    'redirect_public_landings' => (bool) env('REDIRECT_PUBLIC_LANDINGS_TO_PRODUCTION', false),
    'production_site_url' => env('APP_REAL_SITE_URL', 'https://sapius.com.mx'),
    'google_analytics_id' => env('GOOGLE_ANALYTICS_ID', 'G-G0P10R831N'),
];
