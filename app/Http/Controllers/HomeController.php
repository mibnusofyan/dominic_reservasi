<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Event;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\RoomListing;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use Illuminate\Contracts\View\View;

final class HomeController extends Controller
{
    /** Jumlah ulasan di beranda hotel. */
    private const int REVIEWS = 6;

    /** Komentar dan balasan panjang dipotong di beranda. */
    public const int REVIEW_EXCERPT = 300;

    /**
     * Beranda: situs hotel bila host milik sebuah hotel, selain itu situs grup.
     * Daftar hotel untuk situs grup disediakan oleh tata letak situs.
     */
    public function __invoke(CurrentHotel $currentHotel, RoomListing $rooms): View
    {
        $hotel = $currentHotel->get();

        return $hotel === null ? view('landing.home') : $this->hotelHome($hotel, $rooms);
    }

    private function hotelHome(Hotel $hotel, RoomListing $rooms): View
    {
        $hotel->load(['content.media', 'sliders.media']);

        return view('hotel.home', [
            'hotel' => $hotel,
            'content' => $hotel->content,
            'sliders' => $hotel->sliders,
            'galleryItems' => GalleryItem::query()->where('hotel_id', $hotel->id)->with('media')
                ->orderBy('sort_order')->orderBy('id')->limit(8)->get(),
            'favoriteRooms' => $rooms->forHotel($hotel, today(), 3),
            'facilities' => Facility::query()->where('hotel_id', $hotel->id)->with('media')
                ->orderBy('sort_order')->orderBy('id')->limit(4)->get(),
            'events' => Event::query()->where('hotel_id', $hotel->id)->with('media')
                ->latest('starts_on')->latest('id')->limit(4)->get(),
            // Hanya ulasan yang sudah ditampilkan staf (A-02, E-18), terbaru lebih dulu.
            'reviews' => Review::query()->where('hotel_id', $hotel->id)->where('status', ReviewStatus::Published)
                ->with(['member', 'booking'])->latest('id')->limit(self::REVIEWS)->get(),
        ]);
    }
}
