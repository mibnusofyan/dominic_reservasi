<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Hotel\CurrentHotel;
use Illuminate\Contracts\View\View;

final class FacilityController extends Controller
{
    /**
     * Fasilitas hotel, lalu galeri fasilitas: satu kartu per kategori utama yang punya foto,
     * dengan foto pertamanya sebagai sampul. Foto subkategori ikut dihitung ke kategori utamanya.
     */
    public function __invoke(CurrentHotel $currentHotel): View
    {
        $hotel = $currentHotel->require();

        $categories = GalleryCategory::query()
            ->where('hotel_id', $hotel->id)
            ->whereNull('parent_id')
            ->with('children:id,parent_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $photos = GalleryItem::query()
            ->where('hotel_id', $hotel->id)
            ->with('media')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('gallery_category_id');

        $galleryCards = $categories
            ->map(function (GalleryCategory $category) use ($photos): array {
                $items = $category->children->pluck('id')->prepend($category->id)
                    ->flatMap(fn (int $id) => $photos->get($id, collect()));

                return ['category' => $category, 'count' => $items->count(), 'cover' => $items->first()];
            })
            ->filter(fn (array $card): bool => $card['count'] > 0)
            ->values();

        return view('hotel.facilities.index', [
            'hotel' => $hotel,
            'facilities' => Facility::query()->where('hotel_id', $hotel->id)->with('media')
                ->orderBy('sort_order')->orderBy('id')->get(),
            'galleryCards' => $galleryCards,
        ]);
    }
}
