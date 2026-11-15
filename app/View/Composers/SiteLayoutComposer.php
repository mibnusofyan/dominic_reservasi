<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Domain\Catalog\Event;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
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
}
