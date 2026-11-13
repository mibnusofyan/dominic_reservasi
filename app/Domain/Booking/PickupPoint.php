<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Titik penjemputan, hanya untuk hotel yang menawarkannya.
 */
enum PickupPoint: string
{
    case Station = 'station';
    case Terminal = 'terminal';
}
