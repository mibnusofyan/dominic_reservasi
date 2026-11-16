<?php

declare(strict_types=1);

namespace App\Support;

final class Seo
{
    /**
     * Alamat kanonis halaman yang sedang dibuka: tanpa parameter seperti check_in, kecuali nomor halaman
     * pada daftar yang dipecah per halaman.
     */
    public static function canonicalUrl(): string
    {
        $request = request();
        $page = $request->query('page');

        return url()->current().(is_string($page) && ctype_digit($page) && (int) $page > 1 ? '?page='.(int) $page : '');
    }

    /**
     * JSON untuk ditaruh di dalam <script type="application/ld+json">. Tanda < dan > di-escape supaya isi
     * dari database tidak bisa menutup tag script.
     *
     * @param  array<string, mixed>  $data
     */
    public static function jsonLd(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
