<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use Carbon\CarbonImmutable;

/**
 * Harga, jatah, terjual, dan sisa setiap malam dalam sebulan, untuk kalender harga kamar dan extrabed di panel admin
 * (matriks fitur E-13, E-14). Terjual dihitung oleh lembar tarifnya, sama dengan pencarian kamar dan checkout.
 */
final class RateCalendar
{
    /**
     * @return list<CalendarNight> urut tanggal, dari tanggal 1 sampai akhir bulan
     */
    public function month(RateSheet $sheet, CarbonImmutable $month): array
    {
        $first = $month->startOfMonth();
        $last = $month->endOfMonth()->startOfDay();

        $rates = $sheet->rates()
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->get(['date', 'price', 'allotment'])
            ->keyBy(fn (NightlyRate $rate): string => $rate->date->toDateString());
        $sold = $sheet->sold($first->toDateString(), $last->toDateString());
        $today = today()->toDateString();

        $nights = [];
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            $date = $day->toDateString();
            $rate = $rates->get($date);
            $nights[] = new CalendarNight($day, $rate?->price, $rate?->allotment, $sold[$date] ?? 0, $date < $today);
        }

        return $nights;
    }
}
