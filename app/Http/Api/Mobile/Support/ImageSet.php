<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

/**
 * Gambar untuk aplikasi (KONTRAK-API.md §3.1): setiap gambar berupa {thumb, large} dengan alamat absolut. Masukannya
 * hasil HasImages::imageSet(), yang memakai berkas asli selama ukuran turunannya belum dibuat antrean.
 */
final class ImageSet
{
    /**
     * @param  list<array{thumb: string, large: string}>  $images
     * @return list<array{thumb: string, large: string}>
     */
    public static function all(array $images): array
    {
        return array_map(static fn (array $image): array => [
            'thumb' => SiteUrl::absolute($image['thumb']),
            'large' => SiteUrl::absolute($image['large']),
        ], $images);
    }

    /**
     * Gambar pertama (sampul), atau null bila tidak ada.
     *
     * @param  list<array{thumb: string, large: string}>  $images
     * @return array{thumb: string, large: string}|null
     */
    public static function first(array $images): ?array
    {
        return self::all(array_slice($images, 0, 1))[0] ?? null;
    }
}
