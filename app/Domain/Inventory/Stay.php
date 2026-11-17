<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Masa menginap yang dicari atau dipesan: tanggal check-in, jumlah malam, jumlah kamar, dan jumlah tamu.
 * Malam yang dihitung adalah tanggal check-in sampai sehari sebelum check-out.
 */
final readonly class Stay
{
    public CarbonImmutable $checkIn;

    public function __construct(CarbonImmutable $checkIn, public int $nights, public int $rooms, public int $guests)
    {
        if ($nights < 1 || $rooms < 1 || $guests < 1) {
            throw new InvalidArgumentException('Jumlah malam, kamar, dan tamu paling sedikit 1.');
        }

        $this->checkIn = $checkIn->startOfDay();
    }

    public function checkOut(): CarbonImmutable
    {
        return $this->checkIn->addDays($this->nights);
    }

    public function lastNight(): CarbonImmutable
    {
        return $this->checkIn->addDays($this->nights - 1);
    }

    /**
     * Tanggal setiap malam, urut dari check-in.
     *
     * @return list<string> tanggal dalam format Y-m-d
     */
    public function nightDates(): array
    {
        return array_map(fn (int $offset): string => $this->checkIn->addDays($offset)->toDateString(), range(0, $this->nights - 1));
    }
}
