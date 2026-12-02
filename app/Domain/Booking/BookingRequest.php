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
     * @param  string|null  $promoCode  kode promo yang sudah diterima di halaman checkout
     * @param  BookingSource  $source  asal booking: situs, atau aplikasi mobile lewat API-nya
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
        public ?string $promoCode = null,
        public BookingSource $source = BookingSource::Web,
    ) {}
}
