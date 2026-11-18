<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * Stok extrabed per malam (matriks fitur C-07; RANCANGAN-SKEMA.md §3.5):
 * - terjual per malam = jumlah bookings.extrabed_quantity milik booking yang masih memegang stok (pending atau paid)
 *   dan masa menginapnya mencakup malam itu (SoldExtrabeds, sama dengan kalender extrabed di panel admin);
 * - extrabed bisa dipesan bila setiap malam punya tarif lebih dari 0 dan sisanya cukup, sama seperti kamar.
 */
final class ExtrabedStock
{
    public function __construct(private readonly SoldExtrabeds $soldExtrabeds) {}

    /**
     * @param  bool  $lock  kunci baris tarif extrabed semua malam, urut tanggal; hanya di dalam transaksi booking,
     *                      setelah baris tarif kamar dikunci. Terjual dihitung sesudah kunci didapat.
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

        $sold = $this->soldExtrabeds->between($hotelId, $stay->checkIn->toDateString(), $stay->lastNight()->toDateString());

        $prices = [];
        $unitsLeft = null;
        foreach ($stay->nightDates() as $date) {
            $rate = $rates[$date] ?? null;
            $left = $rate === null ? 0 : max(0, $rate->allotment - ($sold[$date] ?? 0));
            $unitsLeft = $unitsLeft === null ? $left : min($unitsLeft, $left);

            if ($rate !== null && $rate->price > 0) {
                $prices[$date] = $rate->price;
            }
        }

        return new ExtrabedAvailability($quantity, $stay, $prices, $unitsLeft ?? 0);
    }
}
