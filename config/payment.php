<?php

declare(strict_types=1);

return [

    /*
    | Penyedia pembayaran untuk booking baru.
    |
    | "doku" untuk staging dan produksi. "fake" hanya untuk lokal dan tes: tagihan dibuat tanpa memanggil penyedia
    | sungguhan, dan halaman pembayaran tiruan bisa menandai booking lunas atau gagal. Nilai itu ditolak di produksi.
    */
    'gateway' => env('PAYMENT_GATEWAY', 'doku'),

    // Batas bayar bila belum ada akun pembayaran aktif di tabel payment_accounts (matriks fitur C-12).
    'default_due_minutes' => 30,

    // Masa simpan catatan komunikasi dengan penyedia pembayaran (payment_logs), dalam bulan. Catatan yang lebih tua
    // dihapus setiap malam; tagihan di tabel payments tetap disimpan. Diputuskan 26 November 2026.
    'log_retention_months' => 12,

    /*
    | Sambungan Doku Checkout. Di produksi, kredensial diambil dari akun pembayaran di database (terenkripsi; akun
    | khusus hotel didahulukan). Di luar produksi, kredensial selalu dari .env dan tidak pernah dari akun hasil impor,
    | supaya salinan data produksi di lokal dan staging tidak memakai kredensial produksi.
    */
    'doku' => [
        'base_url' => env('DOKU_BASE_URL', 'https://api.doku.com'),
        'client_id' => env('DOKU_CLIENT_ID'),
        'secret_key' => env('DOKU_SECRET_KEY'),
        // Detik menunggu jawaban Doku sebelum tagihan dianggap gagal dibuat.
        'timeout' => 15,
    ],

];
