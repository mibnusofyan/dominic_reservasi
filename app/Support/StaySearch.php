<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Inventory\Stay;
use Illuminate\Http\Request;

/**
 * Masa menginap dari formulir cari kamar (parameter check_in, nights, guests, rooms).
 */
final class StaySearch
{
    public const int DEFAULT_GUESTS = 2;

    /**
     * Masa menginap yang dicari, atau null bila formulir cari belum dikirim (tidak ada parameter "nights").
     * Tanggal yang tidak sah atau lampau diganti hari ini; angka yang tidak sah memakai bawaan formulir, dan angka
     * di luar batas booking dibatasi ke batasnya.
     */
    public static function fromRequest(Request $request): ?Stay
    {
        if (! $request->query->has('nights')) {
            return null;
        }

        return new Stay(
            CheckInDate::fromQuery($request->query('check_in')),
            self::number($request->query('nights'), (int) config('booking.max_nights'), 1),
            self::number($request->query('rooms'), (int) config('booking.max_rooms'), 1),
            self::number($request->query('guests'), (int) config('booking.max_guests'), self::DEFAULT_GUESTS),
        );
    }

    /**
     * Parameter alamat yang membawa pencarian ke halaman lain.
     *
     * @return array{check_in: string, nights: int, guests: int, rooms: int}
     */
    public static function query(Stay $stay): array
    {
        return [
            'check_in' => $stay->checkIn->toDateString(),
            'nights' => $stay->nights,
            'guests' => $stay->guests,
            'rooms' => $stay->rooms,
        ];
    }

    private static function number(mixed $value, int $max, int $default): int
    {
        if (! is_string($value) || preg_match('/^\d{1,3}$/', $value) !== 1) {
            return $default;
        }

        return max(1, min($max, (int) $value));
    }
}
