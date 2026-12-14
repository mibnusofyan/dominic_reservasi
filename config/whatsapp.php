<?php

declare(strict_types=1);

return [
    'gemini_demo' => env('WHATSAPP_GEMINI_DEMO', false),
    'gemini_key' => env('GEMINI_API_KEY', ''),
    'enabled' => env('WHATSAPP_ENABLED', false),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN', ''),
    'app_secret' => env('WHATSAPP_APP_SECRET', ''),
    'access_token' => env('WHATSAPP_ACCESS_TOKEN', ''),
    'graph_version' => env('WHATSAPP_GRAPH_VERSION', ''),
];
