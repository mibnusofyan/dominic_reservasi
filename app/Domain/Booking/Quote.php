<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Catalog\Room;
use App\Domain\Inventory\ExtrabedAvailability;
use App\Domain\Inventory\RoomAvailability;
use App\Domain\Inventory\Stay;
use App\Domain\Payment\PaymentTerms;
use App\Domain\Promotion\AppliedDiscount;
use App\Domain\Promotion\Discounts;
use App\Domain\Promotion\LoyaltyCheck;
use App\Domain\Promotion\PromoCheck;

/**
 * Rincian harga satu booking, seluruhnya dihitung server (matriks fitur C-11):
 * subtotal kamar + extrabed − potongan = total; tagihan = total + biaya admin.
 *
 * Potongannya kode promo atau diskon tamu berulang, yang lebih besar (K-05; Discounts).
 */
final readonly class Quote
{
    public ?AppliedDiscount $discount;

    public function __construct(
        public RoomAvailability $room,
        public ExtrabedAvailability $extrabed,
        public PaymentTerms $terms,
        public PromoCheck $promo,
        public LoyaltyCheck $loyalty,
    ) {
        $this->discount = Discounts::choose($promo, $loyalty);
    }

    public function stay(): Stay
    {
        return $this->room->stay;
    }

    public function roomModel(): Room
    {
        return $this->room->room;
    }

    /**
     * Alasan booking tidak bisa dibuat, atau null bila bisa: alasan dari ketersediaan kamar (rate_not_set,
     * sold_out, too_small), extrabed_not_allowed, atau extrabed_unavailable.
     */
    public function problem(): ?string
    {
        return match (true) {
            ! $this->room->isAvailable() => $this->room->status->value,
            $this->extrabed->quantity > 0 && ! $this->roomModel()->allows_extrabed => 'extrabed_not_allowed',
            ! $this->extrabed->isAvailable() => 'extrabed_unavailable',
            default => null,
        };
    }

    public function isBookable(): bool
    {
        return $this->problem() === null;
    }

    public function roomSubtotal(): int
    {
        return (int) $this->room->roomSubtotal();
    }

    public function extrabedTotal(): int
    {
        return $this->extrabed->total();
    }

    /**
     * Subtotal sebelum potongan; dasar perhitungan kode promo dan diskon tamu berulang.
     */
    public function subtotal(): int
    {
        return $this->roomSubtotal() + $this->extrabedTotal();
    }

    public function discountTotal(): int
    {
        return $this->discount !== null ? $this->discount->amount : 0;
    }

    public function total(): int
    {
        return $this->subtotal() - $this->discountTotal();
    }

    public function fee(): int
    {
        return $this->terms->fee;
    }

    public function amountDue(): int
    {
        return $this->total() + $this->fee();
    }
}
