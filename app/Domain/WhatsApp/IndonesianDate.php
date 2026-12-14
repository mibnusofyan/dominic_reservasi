<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Tanggal kalender WIB dalam bahasa Indonesia untuk balasan chat, terlepas dari locale aplikasi. */
final class IndonesianDate
{
    private const array DAYS = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    private const array MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** Misalnya "Sabtu, 12 Desember 2026". */
    public static function long(CarbonInterface|string $date): string
    {
        $date = self::wib($date);

        return self::DAYS[$date->dayOfWeekIso].', '.self::short($date);
    }

    /** Misalnya "12 Desember 2026". */
    public static function short(CarbonInterface|string $date): string
    {
        $date = self::wib($date);

        return $date->day.' '.self::MONTHS[$date->month].' '.$date->year;
    }

    /** Rentang menginap singkat, misalnya "12–14 Desember 2026" atau "31 Desember 2026–2 Januari 2027". */
    public static function period(string $checkIn, string $checkOut): string
    {
        $start = self::wib($checkIn);
        $end = self::wib($checkOut);
        $first = match (true) {
            $start->year !== $end->year => self::short($start),
            $start->month !== $end->month => $start->day.' '.self::MONTHS[$start->month],
            default => (string) $start->day,
        };

        return $first.'–'.self::short($end);
    }

    private static function wib(CarbonInterface|string $date): CarbonImmutable
    {
        return is_string($date) ? CarbonImmutable::parse($date, 'Asia/Jakarta') : CarbonImmutable::instance($date)->setTimezone('Asia/Jakarta');
    }
}
