<?php

declare(strict_types=1);

namespace App\Support;

use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Untuk model yang punya gambar. Setiap gambar punya dua ukuran turunan berformat WebP:
 * "thumb" untuk daftar dan kartu kecil, "large" untuk tampilan utama. Ukuran turunan dibuat
 * lewat antrean; selama belum jadi, alamat gambar aslinya yang dipakai.
 */
trait HasImages
{
    use InteractsWithMedia;

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->fit(Fit::Max, 640, 640)->format('webp')->quality(78);
        $this->addMediaConversion('large')->fit(Fit::Max, 1920, 1920)->format('webp')->quality(80);
    }

    /**
     * Alamat gambar pertama di sebuah koleksi, atau null bila tidak ada.
     */
    public function imageUrl(string $collection, string $conversion = 'large'): ?string
    {
        $media = $this->getFirstMedia($collection);

        return $media === null ? null : self::conversionUrl($media, $conversion);
    }

    /**
     * Alamat semua gambar di sebuah koleksi.
     *
     * @return list<string>
     */
    public function imageUrls(string $collection, string $conversion = 'large'): array
    {
        return array_values($this->getMedia($collection)
            ->map(static fn (Media $media): string => self::conversionUrl($media, $conversion))
            ->all());
    }

    /**
     * Semua gambar di sebuah koleksi, masing-masing dengan alamat ukuran kecil dan besarnya.
     *
     * @return list<array{thumb: string, large: string}>
     */
    public function imageSet(string $collection): array
    {
        return array_values($this->getMedia($collection)
            ->map(static fn (Media $media): array => [
                'thumb' => self::conversionUrl($media, 'thumb'),
                'large' => self::conversionUrl($media, 'large'),
            ])
            ->all());
    }

    private static function conversionUrl(Media $media, string $conversion): string
    {
        return $media->hasGeneratedConversion($conversion) ? $media->getUrl($conversion) : $media->getUrl();
    }
}
