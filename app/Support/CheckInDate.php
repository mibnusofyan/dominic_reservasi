<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Tanggal check-in yang dipilih pengunjung lewat parameter "check_in".
 */
final class CheckInDate
{
    /**
     * Nilai yang tidak sah (bukan tanggal, tanggal mustahil seperti 2026-02-31, tanggal lampau,
     * atau bukan teks) diabaikan, dan hari ini yang dipakai.
     */
    public static function fromQuery(mixed $value): CarbonImmutable
    {
        $today = CarbonImmutable::today();

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return $today;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date === null || $date->format('Y-m-d') !== $value || $date->lessThan($today) ? $today : $date;
    }

    /**
     * Nilai untuk tautan: kosong bila hari ini, supaya alamat tetap bersih.
     */
    public static function queryValue(CarbonInterface $date): ?string
    {
        return $date->isToday() ? null : $date->toDateString();
    }
}
