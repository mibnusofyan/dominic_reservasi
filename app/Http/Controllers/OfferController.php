<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Hotel\CurrentHotel;
use Illuminate\Contracts\View\View;

/**
 * Paket dan promo. Keduanya berbentuk sama: gambar, nama, dan keterangan.
 */
final class OfferController extends Controller
{
    public function packages(CurrentHotel $currentHotel): View
    {
        $hotel = $currentHotel->require();

        return view('hotel.offers.index', [
            'hotel' => $hotel,
            'kind' => 'packages',
            'offers' => Package::query()->where('hotel_id', $hotel->id)->with('media')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function promos(CurrentHotel $currentHotel): View
    {
        $hotel = $currentHotel->require();

        return view('hotel.offers.index', [
            'hotel' => $hotel,
            'kind' => 'promos',
            'offers' => Promo::query()->where('hotel_id', $hotel->id)->with('media')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }
}
