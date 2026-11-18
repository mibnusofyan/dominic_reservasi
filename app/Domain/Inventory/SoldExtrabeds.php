<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use Carbon\CarbonImmutable;

/**
 * Jumlah extrabed terjual per malam di sebuah hotel (matriks fitur C-07; RANCANGAN-SKEMA.md §3.5): jumlah
 * bookings.extrabed_quantity milik booking yang masih memegang stok (menunggu bayar atau lunas) dan masa menginapnya
 * mencakup malam itu. Dipakai bersama oleh checkout (ExtrabedStock) dan kalender extrabed di panel admin.
 */
final class SoldExtrabeds
{
    /**
     * @param  string  $from  malam pertama, Y-m-d
     * @param  string  $to  malam terakhir (ikut dihitung), Y-m-d
     * @return array<string, int> per tanggal Y-m-d; malam tanpa extrabed terjual tidak ada
     */
    public function between(int $hotelId, string $from, string $to): array
    {
        $end = CarbonImmutable::parse($to)->addDay()->toDateString();
        $bookings = Booking::query()
            ->where('hotel_id', $hotelId)
            ->whereIn('status', BookingStatus::holdingInventory())
            ->where('extrabed_quantity', '>', 0)
            ->where('check_in_date', '<', $end)
            ->where('check_out_date', '>', $from)
            ->get(['id', 'check_in_date', 'check_out_date', 'extrabed_quantity']);

        $sold = [];
        foreach ($bookings as $booking) {
            $night = CarbonImmutable::parse(max($booking->check_in_date->toDateString(), $from));
            $until = min($booking->check_out_date->toDateString(), $end);
            for (; $night->toDateString() < $until; $night = $night->addDay()) {
                $date = $night->toDateString();
                $sold[$date] = ($sold[$date] ?? 0) + $booking->extrabed_quantity;
            }
        }
        ksort($sold);

        return $sold;
    }
}
