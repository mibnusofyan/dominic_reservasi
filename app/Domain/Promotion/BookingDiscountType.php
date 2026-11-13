<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

/**
 * Asal potongan pada sebuah booking.
 */
enum BookingDiscountType: string
{
    case PromoCode = 'promo_code';
    case Loyalty = 'loyalty';
    case LegacyVoucher = 'legacy_voucher';
}
