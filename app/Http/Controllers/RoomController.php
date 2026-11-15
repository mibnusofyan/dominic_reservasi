<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomListing;
use App\Domain\Hotel\CurrentHotel;
use App\Support\CheckInDate;
use App\Support\UrlKey;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RoomController extends Controller
{
    /**
     * Daftar kamar hotel, dengan harga malam check-in yang dipilih.
     */
    public function index(Request $request, CurrentHotel $currentHotel, RoomListing $rooms): View
    {
        $hotel = $currentHotel->require();
        $checkIn = CheckInDate::fromQuery($request->query('check_in'));

        return view('hotel.rooms.index', [
            'hotel' => $hotel,
            'rooms' => $rooms->forHotel($hotel, $checkIn),
            'checkIn' => $checkIn,
        ]);
    }

    /**
     * Detail satu kamar. Alamat dengan slug yang tidak sesuai nama kamar saat ini dialihkan
     * ke alamat yang benar.
     */
    public function show(Request $request, CurrentHotel $currentHotel, RoomListing $rooms, string $room): View|RedirectResponse
    {
        $hotel = $currentHotel->require();
        $checkIn = CheckInDate::fromQuery($request->query('check_in'));
        $model = $rooms->find($hotel, UrlKey::id($room), $checkIn);

        if ($model === null) {
            abort(404);
        }

        if ($room !== $model->urlKey()) {
            return redirect()->route('rooms.show', array_filter([
                'room' => $model->urlKey(),
                'check_in' => CheckInDate::queryValue($checkIn),
            ]), 301);
        }

        return view('hotel.rooms.show', [
            'hotel' => $hotel,
            'room' => $model,
            'checkIn' => $checkIn,
            'otherRooms' => $rooms->forHotel($hotel, $checkIn, 4)
                ->reject(fn (Room $other): bool => $other->is($model))
                ->take(3)
                ->values(),
        ]);
    }
}
