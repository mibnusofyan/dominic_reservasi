<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\RoomListing;
use App\Domain\Hotel\CurrentHotel;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class RoomController extends Controller
{
    /**
     * Daftar kamar hotel. Tanggal check-in dari formulir beranda menentukan harga yang ditampilkan;
     * nilai yang tidak sah diabaikan dan hari ini yang dipakai.
     */
    public function index(Request $request, CurrentHotel $currentHotel, RoomListing $rooms): View
    {
        $hotel = $currentHotel->get();
        abort_if($hotel === null, 404);

        $checkIn = $this->checkIn($request);

        return view('hotel.rooms.index', [
            'hotel' => $hotel,
            'rooms' => $rooms->forHotel($hotel, $checkIn),
            'checkIn' => $checkIn,
        ]);
    }

    private function checkIn(Request $request): CarbonImmutable
    {
        $today = CarbonImmutable::today();
        $value = $request->query('check_in');

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return $today;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        // Tanggal seperti 2026-02-31 digeser oleh PHP; yang seperti itu, dan tanggal lampau, ditolak.
        return $date === null || $date->format('Y-m-d') !== $value || $date->lessThan($today) ? $today : $date;
    }
}
