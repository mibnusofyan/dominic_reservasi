<?php

declare(strict_types=1);

namespace App\Http\Admin\Filters;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Pembaca isian filter dari alamat halaman. Isian yang tidak sah menjadi kosong, jadi alamat yang diketik atau disunting
 * tangan tidak pernah berakhir dengan galat.
 */
final class FilterInput
{
    public static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * ID positif, misalnya ID hotel atau staf.
     */
    public static function id(mixed $value): ?int
    {
        $text = self::text($value);

        return ctype_digit($text) && (int) $text > 0 ? (int) $text : null;
    }

    /**
     * Tanggal yang ditulis persis Y-m-d. Tanggal yang tidak ada, misalnya 2026-02-31, ditolak alih-alih digeser ke bulan
     * berikutnya, karena tanggal yang terbaca harus tertulis sama dengan isiannya.
     */
    public static function date(mixed $value): ?CarbonImmutable
    {
        $text = self::text($value);

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $text);
        } catch (Throwable) {
            return null;
        }

        return $date !== null && $date->format('Y-m-d') === $text ? $date : null;
    }
}
