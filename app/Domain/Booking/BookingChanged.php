<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use RuntimeException;

/**
 * Status booking sudah berubah sejak dilihat staf, misalnya booking yang baru saja lunas saat staf hendak membatalkannya.
 */
final class BookingChanged extends RuntimeException {}
