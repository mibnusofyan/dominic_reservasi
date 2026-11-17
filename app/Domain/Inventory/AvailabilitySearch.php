<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ketersediaan dan harga kamar untuk satu masa menginap (matriks fitur C-01 dan C-02; RANCANGAN-SKEMA.md §3.5).
 *
 * Aturannya sama dengan AvailabilityService sistem lama, dengan stok yang dihitung dari jatah per malam:
 * - terjual = jumlah booking_nights.quantity milik booking yang masih memegang stok (pending atau paid);
 * - sisa = jatah − terjual, paling sedikit 0;
 * - kamar tersedia bila setiap malam punya harga lebih dari 0, sisa setiap malam cukup untuk jumlah kamar yang
 *   diminta, dan kapasitasnya cukup untuk semua tamu.
 *
 * Pencarian hanya membaca. Saat booking dibuat, ketersediaan dihitung ulang dengan evaluate() setelah baris harga
 * dikunci, supaya dua booking untuk kamar terakhir tidak sama-sama lolos.
 */
final class AvailabilitySearch
{
    /**
     * @param  Collection<int, Room>  $rooms
     * @return Collection<int, RoomAvailability> dengan urutan yang sama seperti $rooms
     */
    public function forRooms(Collection $rooms, Stay $stay): Collection
    {
        $ids = $rooms->map(fn (Room $room): int => $room->id)->values()->all();
        $from = $stay->checkIn->toDateString();
        $to = $stay->lastNight()->toDateString();

        $rates = [];
        $sold = [];

        if ($ids !== []) {
            foreach (RoomRate::query()->whereIn('room_id', $ids)->whereBetween('date', [$from, $to])->get(['room_id', 'date', 'price', 'allotment']) as $rate) {
                $rates[$rate->room_id][$rate->date->toDateString()] = ['price' => $rate->price, 'allotment' => $rate->allotment];
            }

            $sold = $this->sold($ids, $from, $to);
        }

        return $rooms->toBase()->map(fn (Room $room): RoomAvailability => $this->evaluate($room, $stay, $rates[$room->id] ?? [], $sold[$room->id] ?? []));
    }

    public function forRoom(Room $room, Stay $stay): RoomAvailability
    {
        return $this->forRooms(collect([$room]), $stay)->firstOrFail();
    }

    /**
     * Menilai satu kamar di dalam transaksi booking: baris harga semua malam dikunci lebih dulu, urut tanggal, baru
     * jumlah terjual dihitung. Transaksinya harus READ COMMITTED (App\Support\ReadCommitted), supaya booking yang
     * di-commit transaksi lain selama menunggu kunci ikut terhitung.
     */
    public function lockForBooking(Room $room, Stay $stay): RoomAvailability
    {
        $from = $stay->checkIn->toDateString();
        $to = $stay->lastNight()->toDateString();

        $rates = [];
        $rows = RoomRate::query()
            ->where('room_id', $room->id)
            ->whereBetween('date', [$from, $to])
            ->orderBy('date')
            ->lockForUpdate()
            ->get(['id', 'date', 'price', 'allotment']);

        foreach ($rows as $rate) {
            $rates[$rate->date->toDateString()] = ['price' => $rate->price, 'allotment' => $rate->allotment];
        }

        return $this->evaluate($room, $stay, $rates, $this->sold([$room->id], $from, $to)[$room->id] ?? []);
    }

    /**
     * Jumlah kamar terjual per kamar per malam, dari booking yang masih memegang stok.
     *
     * @param  array<int, int>  $ids  ID kamar
     * @return array<int, array<string, int>>
     */
    private function sold(array $ids, string $from, string $to): array
    {
        $rows = DB::table('booking_nights')
            ->join('bookings', 'bookings.id', '=', 'booking_nights.booking_id')
            ->whereIn('bookings.status', array_map(fn (BookingStatus $status): string => $status->value, BookingStatus::holdingInventory()))
            ->whereIn('booking_nights.room_id', $ids)
            ->whereBetween('booking_nights.date', [$from, $to])
            ->groupBy('booking_nights.room_id', 'booking_nights.date')
            ->selectRaw('booking_nights.room_id, booking_nights.date, SUM(booking_nights.quantity) AS sold')
            ->get();

        $sold = [];
        foreach ($rows as $row) {
            $sold[(int) $row->room_id][substr((string) $row->date, 0, 10)] = (int) $row->sold;
        }

        return $sold;
    }

    /**
     * Menilai satu kamar dari baris harga dan jumlah terjual yang sudah diambil.
     *
     * @param  array<string, array{price: int, allotment: int}>  $rates  baris harga kamar ini per tanggal Y-m-d
     * @param  array<string, int>  $sold  jumlah terjual kamar ini per tanggal Y-m-d
     */
    public function evaluate(Room $room, Stay $stay, array $rates, array $sold): RoomAvailability
    {
        $prices = [];
        $unitsLeft = null;

        foreach ($stay->nightDates() as $date) {
            $rate = $rates[$date] ?? null;
            // Malam tanpa baris harga tidak punya jatah.
            $left = $rate === null ? 0 : max(0, $rate['allotment'] - ($sold[$date] ?? 0));
            $unitsLeft = $unitsLeft === null ? $left : min($unitsLeft, $left);

            if ($rate !== null && $rate['price'] > 0) {
                $prices[$date] = $rate['price'];
            }
        }

        $unitsLeft ??= 0;

        $status = match (true) {
            count($prices) < $stay->nights => AvailabilityStatus::RateNotSet,
            $unitsLeft < $stay->rooms => AvailabilityStatus::SoldOut,
            $stay->guests > $room->capacity * $stay->rooms => AvailabilityStatus::TooSmall,
            default => AvailabilityStatus::Available,
        };

        return new RoomAvailability($room, $stay, $status, $prices, $unitsLeft);
    }
}
