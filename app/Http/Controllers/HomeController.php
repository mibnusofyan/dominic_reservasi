<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Hotel\CurrentHotel;
use Illuminate\Contracts\View\View;

final class HomeController extends Controller
{
    /**
     * Beranda: situs hotel bila host milik sebuah hotel, selain itu situs grup.
     * Daftar hotel untuk situs grup disediakan oleh tata letak situs.
     */
    public function __invoke(CurrentHotel $currentHotel): View
    {
        $hotel = $currentHotel->get();

        return $hotel === null
            ? view('landing.home')
            : view('hotel.home', ['hotel' => $hotel]);
    }
}
