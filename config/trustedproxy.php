<?php

declare(strict_types=1);

/*
| Proxy yang dipercaya untuk alamat IP pengunjung (X-Forwarded-For) dan skema (X-Forwarded-Proto). Dibaca middleware
| TrustProxies di setiap request; header lain dari proxy tidak dipercaya (bootstrap/app.php).
|
| TRUSTED_PROXIES berisi daftar IP atau CIDR yang dipisah koma; kata "cloudflare" diganti rentang IP Cloudflare di
| bawah. Kosong berarti tidak ada proxy yang dipercaya, seperti di lokal: header X-Forwarded-* dari pengunjung diabaikan.
| Situs produksi ada di belakang Cloudflare, jadi tanpa pengaturan ini semua pengunjung tampak beralamat IP Cloudflare
| dan berbagi batas percobaan login, checkout, dan notifikasi.
*/

// Rentang IP resmi Cloudflare, dari https://www.cloudflare.com/ips/ (diambil 26 November 2026). Cloudflare jarang
// mengubahnya; periksa lagi sebelum cutover.
$cloudflare = [
    '173.245.48.0/20',
    '103.21.244.0/22',
    '103.22.200.0/22',
    '103.31.4.0/22',
    '141.101.64.0/18',
    '108.162.192.0/18',
    '190.93.240.0/20',
    '188.114.96.0/20',
    '197.234.240.0/22',
    '198.41.128.0/17',
    '162.158.0.0/15',
    '104.16.0.0/13',
    '104.24.0.0/14',
    '172.64.0.0/13',
    '131.0.72.0/22',
    '2400:cb00::/32',
    '2606:4700::/32',
    '2803:f800::/32',
    '2405:b500::/32',
    '2405:8100::/32',
    '2a06:98c0::/29',
    '2c0f:f248::/32',
];

$proxies = [];

foreach (explode(',', (string) env('TRUSTED_PROXIES', '')) as $entry) {
    $entry = trim($entry);

    if ($entry !== '') {
        array_push($proxies, ...($entry === 'cloudflare' ? $cloudflare : [$entry]));
    }
}

return [
    'proxies' => $proxies === [] ? null : $proxies,

    'cloudflare' => $cloudflare,
];
