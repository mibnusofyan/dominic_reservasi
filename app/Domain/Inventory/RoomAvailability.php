<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Catalog\Room;

/**
 * Ketersediaan dan harga satu kamar untuk satu masa menginap.
 */
final readonly class RoomAvailability
{
    /**
     * @param  array<string, int>  $nightlyPrices  harga satu kamar untuk malam yang sudah berharga, per tanggal Y-m-d
     * @param  int  $unitsLeft  sisa terkecil di antara semua malam; 0 bila ada malam tanpa baris harga
     */
    public function __construct(
        public Room $room,
        public Stay $stay,
        public AvailabilityStatus $status,
        public array $nightlyPrices,
        public int $unitsLeft,
    ) {}

    public function isAvailable(): bool
    {
        return $this->status === AvailabilityStatus::Available;
    }

    /**
     * Harga satu kamar untuk seluruh masa menginap, atau null bila ada malam yang belum berharga.
     */
    public function pricePerRoom(): ?int
    {
        return $this->status === AvailabilityStatus::RateNotSet ? null : array_sum($this->nightlyPrices);
    }

    /**
     * Subtotal kamar: jumlah kamar × harga semua malam, seperti checkout situs lama tetapi tanpa pelipatan harga
     * oleh jumlah ulasan (TL-08). Extrabed dan potongan promo dihitung di rincian harga checkout.
     */
    public function roomSubtotal(): ?int
    {
        $price = $this->pricePerRoom();

        return $price === null ? null : $price * $this->stay->rooms;
    }

    /**
     * Subtotal bila setiap malam memakai harga normal kamar, untuk mencoret harga normal saat subtotal lebih murah.
     */
    public function normalSubtotal(): int
    {
        return $this->room->base_price * $this->stay->nights * $this->stay->rooms;
    }

    /**
     * Jumlah kamar paling sedikit yang menampung semua tamu.
     */
    public function minimumRooms(): int
    {
        return (int) ceil($this->stay->guests / max(1, $this->room->capacity));
    }
}
