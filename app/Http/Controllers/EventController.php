<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Event;
use App\Domain\Hotel\CurrentHotel;
use App\Support\UrlKey;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class EventController extends Controller
{
    /**
     * Berita dan acara hotel, yang terbaru lebih dulu.
     */
    public function index(CurrentHotel $currentHotel): View
    {
        $hotel = $currentHotel->require();

        return view('hotel.events.index', [
            'hotel' => $hotel,
            'events' => Event::query()
                ->where('hotel_id', $hotel->id)
                ->with('media')
                ->orderByRaw('starts_on IS NULL')
                ->orderByDesc('starts_on')
                ->orderByDesc('id')
                ->paginate(12),
        ]);
    }

    public function show(CurrentHotel $currentHotel, string $event): View|RedirectResponse
    {
        $hotel = $currentHotel->require();
        $model = Event::query()->where('hotel_id', $hotel->id)->with('media')->find(UrlKey::id($event));

        if ($model === null) {
            abort(404);
        }

        if ($event !== $model->urlKey()) {
            return redirect()->route('events.show', $model->urlKey(), 301);
        }

        return view('hotel.events.show', ['hotel' => $hotel, 'event' => $model]);
    }
}
