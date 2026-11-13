<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Dari mana booking dibuat.
 */
enum BookingSource: string
{
    case Web = 'web';
    case Mobile = 'mobile';
}
