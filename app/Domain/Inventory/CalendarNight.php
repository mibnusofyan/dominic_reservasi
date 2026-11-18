<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use Carbon\CarbonImmutable;

/**
 * Satu malam di kalender harga kamar: harga dan jatah yang diisi staf, serta terjual dan sisa yang dihitung sistem
 * (K-09). Harga dan jatah kosong bila malam itu belum punya baris tarif.
 */
final readonly class CalendarNight
{
    public function __construct(
        public CarbonImmutable $date,
        public ?int $price,
        public ?int $allotment,
        public int $sold,
        public bool $past,
    ) {}

    public function left(): int
    {
        return max(0, ($this->allotment ?? 0) - $this->sold);
    }

    /**
     * Jatah lebih kecil dari yang sudah terjual, misalnya setelah staf mengurangi jatah.
     */
    public function oversold(): bool
    {
        return $this->sold > ($this->allotment ?? 0);
    }

    public function state(): NightState
    {
        return match (true) {
            $this->price === null => NightState::NotSet,
            $this->price === 0 => NightState::NotForSale,
            $this->left() === 0 => NightState::SoldOut,
            default => NightState::Open,
        };
    }
}
