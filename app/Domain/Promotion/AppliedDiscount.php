<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

/**
 * Potongan yang dipakai sebuah booking: kode promo atau diskon tamu berulang, tidak keduanya (MATRIKS-FITUR.md A.7).
 */
final readonly class AppliedDiscount
{
    /**
     * @param  string  $label  salinan untuk invoice, disimpan di booking_discounts.label
     * @param  int|null  $percent  persen tingkat tamu berulang; null untuk kode promo
     */
    public function __construct(
        public BookingDiscountType $type,
        public int $amount,
        public string $label,
        public ?PromoCode $promo = null,
        public ?int $percent = null,
    ) {}

    public static function fromPromo(PromoCheck $check): self
    {
        return new self(BookingDiscountType::PromoCode, $check->amount, 'Kode '.$check->code, promo: $check->promo);
    }

    public static function fromLoyalty(LoyaltyCheck $check, LoyaltyTier $tier): self
    {
        return new self(BookingDiscountType::Loyalty, $check->amount, 'Tamu berulang '.$tier->discount_percent.'%', percent: $tier->discount_percent);
    }
}
