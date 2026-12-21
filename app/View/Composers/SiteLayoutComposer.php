<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Domain\Catalog\Event;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use App\Http\Controllers\FaviconController;
use App\Support\PlainText;
use App\Support\StructuredData;
use Illuminate\View\View;

/**
 * Data yang dibutuhkan tata letak situs publik di setiap halaman: hotel yang sedang dibuka,
 * daftar hotel dalam grup, isi menu, dan pilihan bahasa.
 */
final class SiteLayoutComposer
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    public function compose(View $view): void
    {
        $view->with($this->build());
    }

    /**
     * @return array<string, mixed>
     */
    private function build(): array
    {
        $hotel = $this->currentHotel->get();

        return [
            'siteHotel' => $hotel,
            'siteHotels' => Hotel::query()
                ->where('is_active', true)
                ->with(['media', 'domains' => fn ($query) => $query->where('is_primary', true)])
                ->orderBy('id')
                ->get(),
            'siteLocales' => (array) config('site.locales'),
            'siteIndexable' => (bool) config('site.indexable'),
            'siteDescription' => $this->description($hotel),
            'siteImage' => $this->image($hotel),
            'siteFavicon' => $this->favicon($hotel),
            // Menu fasilitas: kategori galeri utama yang punya foto, sendiri atau lewat subkategorinya.
            'siteGalleryCategories' => $hotel === null ? collect() : GalleryCategory::query()
                ->where('hotel_id', $hotel->id)
                ->whereNull('parent_id')
                ->where(fn ($query) => $query->whereHas('items')->orWhereHas('children.items'))
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'hotel_id', 'name']),
            // Paket, promo, dan event hanya tampil di menu bila hotel punya isinya.
            'siteHasPackages' => $hotel !== null && Package::query()->where('hotel_id', $hotel->id)->exists(),
            'siteHasPromos' => $hotel !== null && Promo::query()->where('hotel_id', $hotel->id)->exists(),
            'siteHasEvents' => $hotel !== null && Event::query()->where('hotel_id', $hotel->id)->exists(),
        ];
    }

    /**
     * Deskripsi bawaan untuk halaman yang tidak menyediakan deskripsinya sendiri.
     */
    private function description(?Hotel $hotel): string
    {
        if ($hotel === null) {
            return __('site.meta.group');
        }

        $hotel->loadMissing('content');

        return PlainText::excerpt($hotel->content?->translated('overview_description'), 155)
            ?: PlainText::excerpt($hotel->description, 155)
            ?: __('site.meta.hotel', ['hotel' => $hotel->name]);
    }

    /**
     * Gambar bawaan untuk pratinjau tautan: foto slider pertama, foto hotel di situs grup, atau logo hotel.
     */
    private function image(?Hotel $hotel): ?string
    {
        if ($hotel === null) {
            return null;
        }

        $hotel->loadMissing('sliders.media');

        $slide = $hotel->sliders->map(fn ($slider) => $slider->imageUrl('image'))->filter()->first();

        return StructuredData::absolute($slide ?? $hotel->imageUrl('landing') ?? $hotel->imageUrl('logo'));
    }

    /**
     * Favicon situs di <head>: konversi persegi 192×192 PNG milik logo hotel, atau ikon grup sebagai bawaan.
     *
     * @return array{url: string, type: string, sizes: string|null}
     */
    private function favicon(?Hotel $hotel): array
    {
        if ($hotel !== null) {
            $hotel->loadMissing('media');
            $favicon = $hotel->favicon();

            if ($favicon !== null) {
                return [
                    'url' => url($favicon['url']),
                    'type' => $favicon['type'],
                    'sizes' => $favicon['sizes'],
                ];
            }
        }

        return [
            'url' => url('/'.FaviconController::GROUP_PATH),
            'type' => 'image/png',
            'sizes' => Hotel::FAVICON_SIZE.'x'.Hotel::FAVICON_SIZE,
        ];
    }
}
