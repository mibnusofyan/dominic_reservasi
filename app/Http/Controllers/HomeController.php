<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class HomeController extends Controller
{
    public function __invoke(Request $request, CurrentHotel $currentHotel): View
    {
        $hotel = $currentHotel->get();

        if ($hotel !== null) {
            return view('hotel.home', ['hotel' => $hotel]);
        }

        // Tautan ke situs hotel memakai skema dan port request ini, supaya juga benar di lokal dan staging.
        $port = (int) $request->getPort();
        $origin = $request->getScheme().'://%s'.(in_array($port, [80, 443], true) ? '' : ':'.$port);

        return view('landing.home', [
            'hotels' => Hotel::query()
                ->where('is_active', true)
                ->with(['domains' => fn ($query) => $query->where('is_primary', true)])
                ->orderBy('id')
                ->get(),
            'hotelUrl' => static function (Hotel $hotel) use ($origin): ?string {
                $host = $hotel->domains->first()?->host;

                return $host === null ? null : sprintf($origin, $host);
            },
        ]);
    }
}
