<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

/**
 * Bentuk potongan kode promo.
 */
enum PromoDiscountType: string
{
    case Fixed = 'fixed';
    case Percent = 'percent';
}
