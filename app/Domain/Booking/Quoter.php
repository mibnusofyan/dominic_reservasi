<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Catalog\Room;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\ExtrabedStock;
use App\Domain\Inventory\Stay;
use App\Domain\Payment\PaymentTerms;

/**
 * Menyusun rincian harga booking dengan aturan ketersediaan yang sama seperti pencarian kamar.
 */
final class Quoter
{
    public function __construct(
        private readonly AvailabilitySearch $rooms,
        private readonly ExtrabedStock $extrabeds,
    ) {}

    /**
     * Rincian untuk ditampilkan di checkout. Hanya membaca.
     */
    public function quote(Room $room, Stay $stay, int $extrabeds): Quote
    {
        return new Quote(
            $this->rooms->forRoom($room, $stay),
            $this->extrabeds->check($room->hotel_id, $stay, $extrabeds),
            PaymentTerms::forHotel($room->hotel_id),
        );
    }

    /**
     * Rincian di dalam transaksi booking. Urutan kuncinya tetap (RANCANGAN-SKEMA.md §3.5) supaya dua transaksi tidak
     * saling menunggu: tarif kamar semua malam, lalu tarif extrabed semua malam.
     */
    public function lockAndQuote(Room $room, Stay $stay, int $extrabeds): Quote
    {
        $availability = $this->rooms->lockForBooking($room, $stay);

        return new Quote(
            $availability,
            $this->extrabeds->check($room->hotel_id, $stay, $extrabeds, lock: true),
            PaymentTerms::forHotel($room->hotel_id),
        );
    }
}
