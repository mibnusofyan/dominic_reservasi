<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use Illuminate\Support\Collection;

/**
 * Urutan hasil pencarian kamar (matriks fitur C-03).
 */
enum SearchOrder: string
{
    /** Urutan yang diatur hotel. */
    case Recommended = 'recommended';

    case PriceAsc = 'price_asc';

    case PriceDesc = 'price_desc';

    public static function fromQuery(mixed $value): self
    {
        return is_string($value) ? self::tryFrom($value) ?? self::Recommended : self::Recommended;
    }

    /**
     * Kamar yang tersedia selalu di atas, seperti situs lama yang menaruh kamar habis di bawah. Di antara kamar yang
     * tersedia, urutannya menurut pilihan ini; selebihnya tetap dalam urutan semula.
     *
     * @param  Collection<int, RoomAvailability>  $results
     * @return Collection<int, RoomAvailability>
     */
    public function apply(Collection $results): Collection
    {
        // Pengurutan PHP stabil, jadi hasil yang setara tetap dalam urutan semula.
        return $results->sort(function (RoomAvailability $a, RoomAvailability $b): int {
            $byAvailability = (int) $b->isAvailable() <=> (int) $a->isAvailable();

            if ($byAvailability !== 0 || ! $a->isAvailable() || $this === self::Recommended) {
                return $byAvailability;
            }

            return $this === self::PriceAsc
                ? $a->roomSubtotal() <=> $b->roomSubtotal()
                : $b->roomSubtotal() <=> $a->roomSubtotal();
        })->values();
    }
}
