<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;

/**
 * Stok extrabed per malam (matriks fitur C-07; RANCANGAN-SKEMA.md §3.5):
 * - terjual per malam = jumlah bookings.extrabed_quantity milik booking yang masih memegang stok (pending atau paid)
 *   dan masa menginapnya mencakup malam itu;
 * - extrabed bisa dipesan bila setiap malam punya tarif lebih dari 0 dan sisanya cukup, sama seperti kamar.
 */
final class ExtrabedStock
{
    /**
     * @param  bool  $lock  kunci baris tarif extrabed semua malam, urut tanggal; hanya di dalam transaksi booking,
     *                      setelah baris tarif kamar dikunci
     */
    public function check(int $hotelId, Stay $stay, int $quantity, bool $lock = false): ExtrabedAvailability
    {
        if ($quantity === 0) {
            return new ExtrabedAvailability(0, $stay, [], 0);
        }

        $query = ExtrabedRate::query()
            ->where('hotel_id', $hotelId)
            ->whereBetween('date', [$stay->checkIn->toDateString(), $stay->lastNight()->toDateString()])
            ->orderBy('date');

        $rates = [];
        foreach (($lock ? $query->lockForUpdate() : $query)->get(['id', 'date', 'price', 'allotment']) as $rate) {
            $rates[$rate->date->toDateString()] = $rate;
        }

        $sold = array_fill_keys($stay->nightDates(), 0);
        $bookings = Booking::query()
            ->where('hotel_id', $hotelId)
            ->whereIn('status', BookingStatus::holdingInventory())
            ->where('extrabed_quantity', '>', 0)
            ->where('check_in_date', '<', $stay->checkOut()->toDateString())
            ->where('check_out_date', '>', $stay->checkIn->toDateString())
            ->get(['id', 'check_in_date', 'check_out_date', 'extrabed_quantity']);

        foreach ($bookings as $booking) {
            foreach (array_keys($sold) as $date) {
                if ($booking->check_in_date->toDateString() <= $date && $booking->check_out_date->toDateString() > $date) {
                    $sold[$date] += $booking->extrabed_quantity;
                }
            }
        }

        $prices = [];
        $unitsLeft = null;
        foreach ($stay->nightDates() as $date) {
            $rate = $rates[$date] ?? null;
            $left = $rate === null ? 0 : max(0, $rate->allotment - $sold[$date]);
            $unitsLeft = $unitsLeft === null ? $left : min($unitsLeft, $left);

            if ($rate !== null && $rate->price > 0) {
                $prices[$date] = $rate->price;
            }
        }

        return new ExtrabedAvailability($quantity, $stay, $prices, $unitsLeft ?? 0);
    }
}
