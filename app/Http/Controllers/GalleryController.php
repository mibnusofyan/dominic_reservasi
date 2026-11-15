<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Hotel\CurrentHotel;
use App\Support\UrlKey;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class GalleryController extends Controller
{
    /**
     * Foto satu kategori utama, dikelompokkan per subkategori. Alamat sebuah subkategori dialihkan
     * ke kategori utamanya, langsung ke bagian subkategori itu.
     */
    public function __invoke(CurrentHotel $currentHotel, string $category): View|RedirectResponse
    {
        $hotel = $currentHotel->require();

        $model = GalleryCategory::query()
            ->where('hotel_id', $hotel->id)
            ->with('parent')
            ->find(UrlKey::id($category));

        if ($model === null) {
            abort(404);
        }

        if ($model->parent !== null) {
            return redirect()->to(route('gallery.show', $model->parent->urlKey()).'#sub-'.$model->id, 301);
        }

        if ($category !== $model->urlKey()) {
            return redirect()->route('gallery.show', $model->urlKey(), 301);
        }

        $model->load(['children' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')]);

        $photos = GalleryItem::query()
            ->whereIn('gallery_category_id', $model->children->pluck('id')->prepend($model->id))
            ->with('media')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('gallery_category_id');

        // Foto milik kategori utama sendiri tampil lebih dulu, lalu satu bagian per subkategori yang punya foto.
        $sections = collect([$model])->concat($model->children)
            ->map(fn (GalleryCategory $section): array => ['category' => $section, 'photos' => $photos->get($section->id, collect())])
            ->filter(fn (array $section): bool => $section['photos']->isNotEmpty())
            ->values();

        return view('hotel.gallery.show', [
            'hotel' => $hotel,
            'category' => $model,
            'sections' => $sections,
        ]);
    }
}
