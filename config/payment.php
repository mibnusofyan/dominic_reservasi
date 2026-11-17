<?php

declare(strict_types=1);

return [

    /*
    | Penyedia pembayaran untuk booking baru.
    |
    | "fake" hanya untuk lokal dan tes: tagihan dibuat tanpa memanggil penyedia sungguhan, dan halaman pembayaran
    | tiruan bisa menandai booking lunas atau gagal. Nilai ini ditolak di produksi. Sambungan Doku dipasang bersama
    | kredensial sandbox; sampai itu, "doku" membuat pembuatan tagihan gagal dengan aman dan booking dibatalkan.
    */
    'gateway' => env('PAYMENT_GATEWAY', 'doku'),

    // Batas bayar bila belum ada akun pembayaran aktif di tabel payment_accounts (matriks fitur C-12).
    'default_due_minutes' => 30,

];
