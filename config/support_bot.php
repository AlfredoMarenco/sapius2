<?php

return [
    'enabled' => (bool) env('SUPPORT_BOT_ENABLED', true),
    'primary_provider' => env('SUPPORT_BOT_PRIMARY_PROVIDER', 'gemini'),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_SUPPORT_MODEL', 'gemini-2.5-flash'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 8),
    ],

    'ollama' => [
        'enabled' => (bool) env('OLLAMA_SUPPORT_ENABLED', true),
        'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_SUPPORT_MODEL', 'sapius-soporte:v1'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 10),
        'max_server_load' => (float) env('OLLAMA_MAX_SERVER_LOAD', 5.0),
    ],

    'max_history_messages' => 8,
    'max_message_length' => 1200,
];
