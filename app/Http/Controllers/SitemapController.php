<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Event;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;
use XMLWriter;

/**
 * sitemap.xml untuk host yang sedang dibuka. Setiap situs hotel punya sitemap sendiri, karena sitemap
 * hanya boleh memuat alamat di host yang sama.
 */
final class SitemapController extends Controller
{
    public function __invoke(CurrentHotel $currentHotel): Response
    {
        $hotel = $currentHotel->get();
        $urls = $hotel === null ? [[route('home'), null]] : $this->hotelUrls($hotel);
        $urls[] = [route('privacy'), null];

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach ($urls as [$loc, $lastModified]) {
            $xml->startElement('url');
            $xml->writeElement('loc', $loc);

            if ($lastModified !== null) {
                $xml->writeElement('lastmod', $lastModified->toDateString());
            }

            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * @return list<array{string, CarbonInterface|null}>
     */
    private function hotelUrls(Hotel $hotel): array
    {
        $urls = [[route('home'), null], [route('rooms.index'), null]];

        $rooms = Room::query()->where('hotel_id', $hotel->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        foreach ($rooms as $room) {
            $urls[] = [route('rooms.show', $room->urlKey()), $room->updated_at];
        }

        $urls[] = [route('facilities.index'), null];

        $categories = GalleryCategory::query()
            ->where('hotel_id', $hotel->id)
            ->whereNull('parent_id')
            ->where(fn ($query) => $query->whereHas('items')->orWhereHas('children.items'))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($categories as $category) {
            $urls[] = [route('gallery.show', $category->urlKey()), null];
        }

        if (Package::query()->where('hotel_id', $hotel->id)->exists()) {
            $urls[] = [route('packages.index'), null];
        }

        if (Promo::query()->where('hotel_id', $hotel->id)->exists()) {
            $urls[] = [route('promos.index'), null];
        }

        $events = Event::query()->where('hotel_id', $hotel->id)->orderByDesc('id')->get();

        if ($events->isNotEmpty()) {
            $urls[] = [route('events.index'), null];

            foreach ($events as $event) {
                $urls[] = [route('events.show', $event->urlKey()), $event->updated_at];
            }
        }

        return $urls;
    }
}
