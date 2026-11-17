<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomListing;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\SearchOrder;
use App\Support\CheckInDate;
use App\Support\StaySearch;
use App\Support\UrlKey;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RoomController extends Controller
{
    /**
     * Daftar kamar hotel. Tanpa formulir cari, ini katalog dengan harga malam check-in yang dipilih; dengan
     * formulir cari, setiap kamar diperiksa ketersediaan dan harganya untuk seluruh masa menginap.
     */
    public function index(Request $request, CurrentHotel $currentHotel, RoomListing $rooms, AvailabilitySearch $search): View
    {
        $hotel = $currentHotel->require();
        $stay = StaySearch::fromRequest($request);

        if ($stay === null) {
            $checkIn = CheckInDate::fromQuery($request->query('check_in'));

            return view('hotel.rooms.index', [
                'hotel' => $hotel,
                'rooms' => $rooms->forHotel($hotel, $checkIn),
                'checkIn' => $checkIn,
            ]);
        }

        $order = SearchOrder::fromQuery($request->query('sort'));

        return view('hotel.rooms.search', [
            'hotel' => $hotel,
            'stay' => $stay,
            'order' => $order,
            'results' => $order->apply($search->forRooms($rooms->searchable($hotel), $stay)),
        ]);
    }

    /**
     * Detail satu kamar. Alamat dengan slug yang tidak sesuai nama kamar saat ini dialihkan ke alamat yang benar.
     * Dengan formulir cari, halaman ini juga menampilkan ketersediaan dan rincian harga masa menginap itu.
     */
    public function show(Request $request, CurrentHotel $currentHotel, RoomListing $rooms, AvailabilitySearch $search, string $room): View|RedirectResponse
    {
        $hotel = $currentHotel->require();
        $stay = StaySearch::fromRequest($request);
        $checkIn = $stay !== null ? $stay->checkIn : CheckInDate::fromQuery($request->query('check_in'));
        $model = $rooms->find($hotel, UrlKey::id($room), $checkIn);

        if ($model === null) {
            abort(404);
        }

        if ($room !== $model->urlKey()) {
            $query = $stay !== null ? StaySearch::query($stay) : array_filter(['check_in' => CheckInDate::queryValue($checkIn)]);

            return redirect()->route('rooms.show', ['room' => $model->urlKey()] + $query, 301);
        }

        return view('hotel.rooms.show', [
            'hotel' => $hotel,
            'room' => $model,
            'checkIn' => $checkIn,
            'stay' => $stay,
            'availability' => $stay === null ? null : $search->forRooms(collect([$model]), $stay)->first(),
            'otherRooms' => $rooms->forHotel($hotel, $checkIn, 4)
                ->reject(fn (Room $other): bool => $other->is($model))
                ->take(3)
                ->values(),
        ]);
    }
}
