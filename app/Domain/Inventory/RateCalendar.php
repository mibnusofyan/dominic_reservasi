<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Catalog\Room;
use Carbon\CarbonImmutable;

/**
 * Harga, jatah, terjual, dan sisa satu kamar untuk setiap malam dalam sebulan, untuk kalender harga di panel admin
 * (matriks fitur E-13). Terjual dihitung sama dengan pencarian kamar (SoldRooms).
 */
final class RateCalendar
{
    public function __construct(private readonly SoldRooms $soldRooms) {}

    /**
     * @return list<CalendarNight> urut tanggal, dari tanggal 1 sampai akhir bulan
     */
    public function month(Room $room, CarbonImmutable $month): array
    {
        $first = $month->startOfMonth();
        $last = $month->endOfMonth()->startOfDay();

        $rates = RoomRate::query()
            ->where('room_id', $room->id)
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->get(['date', 'price', 'allotment'])
            ->keyBy(fn (RoomRate $rate): string => $rate->date->toDateString());
        $sold = $this->soldRooms->between([$room->id], $first->toDateString(), $last->toDateString())[$room->id] ?? [];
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
