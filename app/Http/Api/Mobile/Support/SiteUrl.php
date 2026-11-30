<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

/**
 * Alamat absolut untuk aplikasi. Situs dilayani dari beberapa domain, sehingga gambar (disk public) dan route situs
 * memakai alamat relatif, sedangkan aplikasi tidak punya host untuk melengkapinya. Alamat relatif diawali
 * config mobile.site_url; alamat yang sudah absolut dikembalikan apa adanya.
 */
final class SiteUrl
{
    public static function absolute(string $url): string
    {
        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        return rtrim((string) config('mobile.site_url'), '/').'/'.ltrim($url, '/');
    }
}
