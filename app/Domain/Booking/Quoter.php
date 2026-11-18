<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Catalog\Room;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\ExtrabedAvailability;
use App\Domain\Inventory\ExtrabedStock;
use App\Domain\Inventory\RoomAvailability;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Payment\PaymentTerms;
use App\Domain\Promotion\Discounts;

/**
 * Menyusun rincian harga booking dengan aturan ketersediaan yang sama seperti pencarian kamar.
 */
final class Quoter
{
    public function __construct(
        private readonly AvailabilitySearch $rooms,
        private readonly ExtrabedStock $extrabeds,
        private readonly Discounts $discounts,
    ) {}

    /**
     * Rincian untuk ditampilkan di checkout. Hanya membaca. Tanpa member, diskon tamu berulang tidak dihitung.
     */
    public function quote(Room $room, Stay $stay, int $extrabeds, ?Member $member = null, mixed $promoCode = null): Quote
    {
        return $this->assemble(
            $room,
            $this->rooms->forRoom($room, $stay),
            $this->extrabeds->check($room->hotel_id, $stay, $extrabeds),
            $member,
            $promoCode,
            lock: false,
        );
    }

    /**
     * Rincian di dalam transaksi booking. Urutan kuncinya tetap (RANCANGAN-SKEMA.md §3.5) supaya dua transaksi tidak
     * saling menunggu: tarif kamar semua malam, lalu tarif extrabed semua malam, lalu kode promo.
     */
    public function lockAndQuote(Room $room, Stay $stay, int $extrabeds, Member $member, mixed $promoCode = null): Quote
    {
        $availability = $this->rooms->lockForBooking($room, $stay);
        $extrabed = $this->extrabeds->check($room->hotel_id, $stay, $extrabeds, lock: true);

        return $this->assemble($room, $availability, $extrabed, $member, $promoCode, lock: true);
    }

    private function assemble(Room $room, RoomAvailability $availability, ExtrabedAvailability $extrabed, ?Member $member, mixed $promoCode, bool $lock): Quote
    {
        $subtotal = (int) $availability->roomSubtotal() + $extrabed->total();

        return new Quote(
            $availability,
            $extrabed,
            PaymentTerms::forHotel($room->hotel_id),
            $this->discounts->promo($promoCode, $room->hotel_id, $member, $subtotal, $lock),
            $this->discounts->loyalty($member, $subtotal),
        );
    }
}
