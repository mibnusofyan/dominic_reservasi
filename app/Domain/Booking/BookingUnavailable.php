<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use RuntimeException;

/**
 * Kamar atau extrabed tidak lagi bisa dipesan saat booking dibuat, misalnya karena kamar terakhir baru saja dipesan
 * orang lain. Alasannya sama dengan Quote::problem().
 */
final class BookingUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Booking tidak bisa dibuat: '.$reason);
    }
}
