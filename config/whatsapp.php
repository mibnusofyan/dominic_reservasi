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

    // Nilai awal masa simpan (hari) untuk perintah terjadwal whatsapp:prune; angka akhir ditetapkan hotel sebelum pilot.
    'retention' => [
        // Riwayat & isian percakapan, nomor tujuan terenkripsi, dan teks balasan dikosongkan sesudah melewati batas ini.
        'content_days' => (int) env('WHATSAPP_CONTENT_RETENTION_DAYS', 7),
        // Kunci deduplikasi (phone_number_id + inbound_id) dipertahankan minimal 7 hari, mengikuti periode kirim ulang Meta.
        'dedup_days' => (int) env('WHATSAPP_DEDUP_RETENTION_DAYS', 14),
        // Jejak panggilan Gemini (tanpa teks tamu/balasan); ikut terhapus bila baris pesan pemicunya sudah dihapus.
        'trace_days' => (int) env('WHATSAPP_TRACE_RETENTION_DAYS', 14),
    ],
];
