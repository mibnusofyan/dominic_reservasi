<?php

declare(strict_types=1);

return [

    /*
    | Bahasa situs publik: kode → nama yang ditampilkan di pemilih bahasa.
    | Bahasa bawaan diatur lewat APP_LOCALE (Indonesia). Pilihan bahasa disimpan di sesi, bukan di alamat,
    | sehingga mesin pencari hanya mengindeks versi bahasa Indonesia (diputuskan 16 November 2026).
    */
    'locales' => [
        'id' => 'Indonesia',
        'en' => 'English',
    ],

    /*
    | Boleh diindeks mesin pencari. Bawaannya hanya di produksi. Lokal dan staging diberi tanda noindex lewat
    | tag robots dan header X-Robots-Tag; robots.txt di sana tetap membolehkan perayapan supaya tanda itu
    | terbaca. Staging juga dilindungi kata sandi (site.access di bawah), karena memuat salinan data produksi.
    */
    'indexable' => (bool) env('SITE_INDEXABLE', env('APP_ENV') === 'production'),

    /*
    | Kata sandi situs di luar produksi (middleware RequireSitePassword), diputuskan 29 November 2026 untuk staging.
    | Bila keduanya terisi, setiap halaman di semua host meminta nama pengguna dan kata sandi lewat browser (HTTP
    | Basic); keduanya kosong mematikannya, dan terisi sebagian menolak semua request. Notifikasi Doku dan /up tidak
    | terkena. Di produksi tidak berlaku. Nama pengguna tidak boleh memuat titik dua.
    */
    'access' => [
        'user' => env('SITE_ACCESS_USER'),
        'password' => env('SITE_ACCESS_PASSWORD'),
    ],

    /*
    | HTTP Strict Transport Security: berapa detik browser hanya memakai HTTPS untuk host situs setelah membukanya
    | lewat HTTPS (middleware SecurityHeaders). Bawaannya 1 tahun (diputuskan 27 November 2026). Tanpa
    | includeSubDomains, supaya subdomain dominicgroups.com lain di luar aplikasi ini tidak ikut terkena. 0 mematikannya.
    */
    'hsts_max_age' => (int) env('SITE_HSTS_MAX_AGE', 31_536_000),

    /*
    | Content-Security-Policy di halaman HTML (App\Support\ContentSecurityPolicy): "enforce" menolak skrip, gaya, dan
    | bingkai dari luar kebijakan (bawaan, diputuskan 27 November 2026); "report-only" hanya melaporkan pelanggaran di
    | konsol browser; "off" mematikannya. Nilai lain dianggap "enforce".
    */
    'csp' => env('SITE_CSP', 'enforce'),

];
