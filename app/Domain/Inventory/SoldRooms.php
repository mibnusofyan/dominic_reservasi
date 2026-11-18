<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Booking\BookingStatus;
use Illuminate\Support\Facades\DB;

/**
 * Jumlah kamar terjual per kamar per malam (RANCANGAN-SKEMA.md §3.5): jumlah booking_nights.quantity milik booking yang
 * masih memegang stok, yaitu yang menunggu pembayaran atau lunas. Dipakai pencarian, pembuatan booking, dan kalender
 * harga di panel admin, supaya ketiganya memakai hitungan yang sama.
 */
final class SoldRooms
{
    /**
     * @param  array<int, int>  $roomIds
     * @param  string  $from  malam pertama, Y-m-d
     * @param  string  $to  malam terakhir, Y-m-d
     * @return array<int, array<string, int>> per kamar, lalu per tanggal Y-m-d; malam tanpa penjualan tidak ada
     */
    public function between(array $roomIds, string $from, string $to): array
    {
        if ($roomIds === []) {
            return [];
        }

        $rows = DB::table('booking_nights')
            ->join('bookings', 'bookings.id', '=', 'booking_nights.booking_id')
            ->whereIn('bookings.status', array_map(fn (BookingStatus $status): string => $status->value, BookingStatus::holdingInventory()))
            ->whereIn('booking_nights.room_id', $roomIds)
            ->whereBetween('booking_nights.date', [$from, $to])
            ->groupBy('booking_nights.room_id', 'booking_nights.date')
            ->selectRaw('booking_nights.room_id, booking_nights.date, SUM(booking_nights.quantity) AS sold')
            ->get();

        $sold = [];
        foreach ($rows as $row) {
            $sold[(int) $row->room_id][substr((string) $row->date, 0, 10)] = (int) $row->sold;
        }

        return $sold;
    }
}
