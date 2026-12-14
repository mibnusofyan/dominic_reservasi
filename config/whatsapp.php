<?php

declare(strict_types=1);

return [
    // PHPUnit menulis value="false" sebagai teks kosong dan .env bisa berisi 1, jadi saklar gemini_demo dan enabled
    // diubah ke boolean, seperti MOBILE_API_ENABLED.
    'gemini_demo' => (bool) env('WHATSAPP_GEMINI_DEMO', false),
    'gemini_key' => env('GEMINI_API_KEY', ''),
    'enabled' => (bool) env('WHATSAPP_ENABLED', false),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN', ''),
    'app_secret' => env('WHATSAPP_APP_SECRET', ''),
    'access_token' => env('WHATSAPP_ACCESS_TOKEN', ''),
    'graph_version' => env('WHATSAPP_GRAPH_VERSION', ''),
];
