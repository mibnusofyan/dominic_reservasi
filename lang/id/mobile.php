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
        'INVALID_CREDENTIALS' => 'Email atau password salah.',
        'GOOGLE_TOKEN_INVALID' => 'Masuk lewat Google tidak berhasil. Coba lagi.',
        'GOOGLE_EMAIL_UNVERIFIED' => 'Email akun Google Anda belum diverifikasi oleh Google.',
        'ACCOUNT_UNAVAILABLE' => 'Akun ini tidak aktif.',
        'EMAIL_ALREADY_VERIFIED' => 'Email Anda sudah terverifikasi.',
        'CODE_INVALID' => 'Kode salah.',
        'CODE_EXPIRED' => 'Kode sudah tidak berlaku. Minta kode baru.',
        'PROVIDER_UNAVAILABLE' => 'Layanan Google sedang tidak dapat dihubungi. Coba lagi nanti.',
    ],

    // Nama isian di pesan validasi (MobileRequest).
    'attributes' => [
        'hotel_id' => 'hotel',
        'check_in' => 'tanggal check-in',
        'check_out' => 'tanggal check-out',
        'rooms' => 'jumlah kamar',
        'guests' => 'jumlah tamu',
        'sort' => 'urutan',
        'page' => 'halaman',
        'per_page' => 'jumlah per halaman',
        'email' => 'email',
        'password' => 'password',
        'current_password' => 'password saat ini',
        'first_name' => 'nama depan',
        'last_name' => 'nama belakang',
        'phone' => 'nomor telepon',
        'country_id' => 'negara',
        'privacy' => 'persetujuan kebijakan privasi',
        'accepts_marketing' => 'persetujuan email promosi',
        'code' => 'kode',
        'device_id' => 'ID perangkat',
        'id_token' => 'token Google',
    ],

    'validation' => [
        'check_in_past' => 'Tanggal check-in sudah lewat.',
        'check_out_order' => 'Tanggal check-out harus setelah tanggal check-in.',
        'max_nights' => 'Lama menginap paling lama :max malam.',
        'code_format' => 'Kode terdiri dari 6 angka.',
    ],

    // Akun (docs/mobile/KONTRAK-API.md §4).
    'account' => [
        'code_cooldown' => '{1} Kode baru bisa diminta lagi dalam 1 detik.|[2,*] Kode baru bisa diminta lagi dalam :seconds detik.',
        'register_again' => 'Pendaftaran untuk email ini tidak ditemukan atau sudah lewat 24 jam. Silakan daftar ulang.',
        'no_email' => 'Akun ini belum punya email. Tambahkan email lewat profil di situs.',
        'google_unavailable' => 'Masuk lewat Google belum tersedia di aplikasi.',
    ],

    // Email kode 6 digit (MemberEmailCode). Salam penutupnya memakai teks email situs.
    'code_mail' => [
        'greeting' => 'Halo,',
        'expiry' => 'Kode ini berlaku :minutes menit. Jangan berikan kode ini kepada siapa pun, termasuk yang mengaku staf hotel.',
        'register' => [
            'subject' => 'Kode verifikasi pendaftaran',
            'intro' => 'Masukkan kode ini di aplikasi :app untuk menyelesaikan pendaftaran:',
            'ignore' => 'Bila Anda tidak mendaftar, abaikan email ini.',
        ],
        'reset_password' => [
            'subject' => 'Kode untuk mengatur password',
            'intro' => 'Masukkan kode ini di aplikasi :app untuk mengatur password baru:',
            'ignore' => 'Bila Anda tidak memintanya, abaikan email ini. Password Anda tidak berubah.',
        ],
        'verify_email' => [
            'subject' => 'Kode verifikasi email',
            'intro' => 'Masukkan kode ini di aplikasi :app untuk memverifikasi email Anda:',
            'ignore' => 'Bila Anda tidak memintanya, abaikan email ini.',
        ],
    ],
];
