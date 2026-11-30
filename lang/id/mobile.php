<?php

declare(strict_types=1);

// Teks API aplikasi mobile (app/Http/Api/Mobile).
return [
    // Pesan bawaan setiap kode galat (ErrorCode). Aplikasi bercabang menurut kodenya; pesannya ditampilkan ke tamu.
    'errors' => [
        'VALIDATION_FAILED' => 'Data belum lengkap atau tidak valid.',
        'UNAUTHENTICATED' => 'Silakan masuk terlebih dahulu.',
        'ACCESS_KEY_INVALID' => 'Aplikasi ini tidak diizinkan memakai layanan ini.',
        'FORBIDDEN' => 'Akses ditolak.',
        'NOT_FOUND' => 'Data tidak ditemukan.',
        'METHOD_NOT_ALLOWED' => 'Metode HTTP ini tidak didukung untuk endpoint tersebut.',
        'RATE_LIMITED' => 'Terlalu banyak permintaan. Coba lagi sebentar lagi.',
        'BAD_REQUEST' => 'Permintaan tidak dapat diproses.',
        'SERVER_ERROR' => 'Terjadi kesalahan di server.',
        'MOBILE_API_DISABLED' => 'Layanan aplikasi belum tersedia.',
        'SERVICE_UNAVAILABLE' => 'Layanan sedang tidak tersedia. Coba lagi nanti.',
    ],
];
