<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\Stay;

/**
 * Isian checkout yang sudah diperiksa formulir.
 */
final readonly class BookingRequest
{
    /**
     * @param  int  $expectedAmount  tagihan yang ditampilkan ke tamu; booking ditolak bila hitungan ulang berbeda
     */
    public function __construct(
        public Hotel $hotel,
        public Room $room,
        public Stay $stay,
        public int $extrabeds,
        public ?PickupPoint $pickupPoint,
        public ?string $specialRequest,
        public string $guestName,
        public string $guestPhone,
        public int $expectedAmount,
    ) {}
}
