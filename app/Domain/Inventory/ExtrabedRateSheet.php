<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Harga dan jatah extrabed sebuah hotel per malam (extrabed_rates; matriks fitur E-14, C-07). Terjual dihitung sama
 * dengan checkout (SoldExtrabeds).
 */
final readonly class ExtrabedRateSheet implements RateSheet
{
    public const string LOG = 'extrabed_rates';

    public function __construct(public Hotel $hotel, private SoldExtrabeds $soldExtrabeds) {}

    /**
     * @return Builder<ExtrabedRate>
     */
    public function rates(): Builder
    {
        return ExtrabedRate::query()->where('hotel_id', $this->hotel->id);
    }

    public function owner(): array
    {
        return ['hotel_id' => $this->hotel->id];
    }

    public function subject(): Model
    {
        return $this->hotel;
    }

    public function hotelId(): int
    {
        return $this->hotel->id;
    }

    public function logName(): string
    {
        return self::LOG;
    }

    public function sold(string $from, string $to): array
    {
        return $this->soldExtrabeds->between($this->hotel->id, $from, $to);
    }
}
