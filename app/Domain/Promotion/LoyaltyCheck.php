<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

/**
 * Hasil pemeriksaan diskon tamu berulang untuk satu member dan satu booking.
 */
final readonly class LoyaltyCheck
{
    /**
     * @param  int  $paidStays  jumlah menginap lunas yang tanggal check-out-nya sudah lewat, di semua hotel
     * @param  LoyaltyTier|null  $tier  tingkat yang berlaku, atau null bila belum mencapai tingkat mana pun
     * @param  int  $amount  potongan dari tingkat itu
     */
    public function __construct(
        public int $paidStays,
        public ?LoyaltyTier $tier,
        public int $amount,
    ) {}

    public static function none(): self
    {
        return new self(0, null, 0);
    }
}
