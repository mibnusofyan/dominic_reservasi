<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * Ketersediaan dan harga extrabed sebuah hotel untuk satu masa menginap.
 */
final readonly class ExtrabedAvailability
{
    /**
     * @param  array<string, int>  $nightlyPrices  harga satu extrabed untuk malam yang sudah berharga, per tanggal Y-m-d
     * @param  int  $unitsLeft  sisa terkecil di antara semua malam; 0 bila ada malam tanpa tarif
     */
    public function __construct(
        public int $quantity,
        public Stay $stay,
        public array $nightlyPrices,
        public int $unitsLeft,
    ) {}

    /**
     * Tanpa extrabed selalu tersedia. Dengan extrabed, setiap malam harus berharga dan sisanya cukup.
     */
    public function isAvailable(): bool
    {
        return $this->quantity === 0
            || (count($this->nightlyPrices) === $this->stay->nights && $this->unitsLeft >= $this->quantity);
    }

    /**
     * Jumlah extrabed × harga semua malam (matriks fitur C-07). Sistem lama menagih harga tanggal check-in satu kali.
     */
    public function total(): int
    {
        return $this->quantity * array_sum($this->nightlyPrices);
    }
}
