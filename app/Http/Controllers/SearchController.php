<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomListing;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\RoomAvailability;
use App\Domain\Inventory\SearchOrder;
use App\Support\StaySearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Pencarian kamar di semua hotel (matriks fitur C-02), di situs grup maupun situs hotel. Setiap kamar ditautkan
 * ke halaman detailnya di situs hotelnya sendiri, dengan pencarian yang sama. Bisa dipakai tanpa masuk (C-04).
 */
final class SearchController extends Controller
{
    public function __invoke(Request $request, RoomListing $rooms, AvailabilitySearch $search): View
    {
        $stay = StaySearch::fromRequest($request);

        if ($stay === null) {
            return view('search.index', ['stay' => null, 'results' => collect(), 'urls' => [], 'order' => SearchOrder::Recommended]);
        }

        // Kamar hotel yang belum punya domain tidak bisa ditautkan, jadi tidak ditampilkan.
        $candidates = $rooms->searchable()->filter(fn (Room $room): bool => $room->hotel->url() !== null)->values();
        $order = SearchOrder::fromQuery($request->query('sort'));
        $results = $order->apply($search->forRooms($candidates, $stay));

        $urls = $results->mapWithKeys(fn (RoomAvailability $result): array => [
            $result->room->id => $result->room->hotel->url().route('rooms.show', ['room' => $result->room->urlKey()] + StaySearch::query($stay), false),
        ])->all();

        return view('search.index', ['stay' => $stay, 'results' => $results, 'urls' => $urls, 'order' => $order]);
    }
}
