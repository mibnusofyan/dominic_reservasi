<?php

declare(strict_types=1);

/*
| API aplikasi mobile di /api/mobile/v1 (docs/mobile/RENCANA-PENGEMBANGAN.md). Rincian field: docs/mobile/KONTRAK-API.md.
*/

return [
    /*
    | Bila mati, setiap endpoint API mobile menjawab 503 MOBILE_API_DISABLED. Bawaannya mati, supaya produksi tidak
    | membuka API sebelum aplikasinya dirilis.
    */
    'enabled' => (bool) env('MOBILE_API_ENABLED', false),

    /*
    | Kunci akses API di luar produksi (keputusan M-10). Bila diisi, setiap request harus membawa header X-Api-Key dengan
    | nilai ini. Staging memuat salinan data produksi, sedangkan kata sandi situs (HTTP Basic) tidak bisa dipakai bersama
    | token Bearer aplikasi. Kosong mematikannya. Di produksi pemeriksaan ini tidak pernah berjalan.
    */
    'access_key' => env('MOBILE_API_ACCESS_KEY'),

    /*
    | Alamat situs untuk URL absolut di jawaban API: gambar (disk public memakai alamat relatif /storage) dan halaman situs
    | seperti kebijakan privasi. Harus bisa dijangkau ponsel; di produksi host situs grup, https://dominicgroups.com.
    */
    'site_url' => env('MOBILE_SITE_URL', env('APP_URL', 'http://localhost')),

    /*
    | Hotel yang tampil di aplikasi (keputusan M-03): kode hotel dipisah koma, misalnya "DM,VN". Kosong berarti semua
    | hotel aktif, sama dengan pencarian situs. Hotel di luar daftar diperlakukan seperti tidak ada (HotelScope).
    */
    'hotels' => array_values(array_filter(array_map(
        static fn (string $code): string => strtoupper(trim($code)),
        explode(',', (string) env('MOBILE_HOTELS', '')),
    ))),

    /*
    | Login Google dari aplikasi (docs/mobile/KONTRAK-API.md §4.4.2). ID token diterima bila penerimanya (aud) salah satu
    | client ID ini, dipisah koma. Bawaannya client OAuth "Web" situs (GOOGLE_CLIENT_ID), yang juga dipakai aplikasi sebagai
    | serverClientId. Kosong berarti login Google aplikasi belum tersedia (503).
    */
    'google' => [
        'client_ids' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('MOBILE_GOOGLE_CLIENT_IDS', (string) env('GOOGLE_CLIENT_ID', ''))),
        ))),
        'certs_url' => 'https://www.googleapis.com/oauth2/v3/certs',
        'timeout_seconds' => 5,
    ],

    /*
    | Alamat aplikasi untuk satu booking, dipakai tombol halaman /mobile/return/{code} setelah membayar (keputusan M-09;
    | docs/mobile/KONTRAK-API.md §5.4). {code} diganti kode booking. Skemanya didaftarkan aplikasi (intent filter).
    */
    'app_booking_url' => env('MOBILE_APP_BOOKING_URL', 'dominic://bookings/{code}'),
];
