<?php

declare(strict_types=1);

namespace App\Support;

final class Money
{
    /**
     * Nominal rupiah untuk ditampilkan, misalnya "Rp255.000".
     */
    public static function rupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /**
     * Angka yang diketik staf, tanpa awalan "Rp", spasi, dan pemisah ribuan, seperti di sistem lama; tanda minus tetap
     * ada, jadi tetap ditolak validasi. Selain teks, nilainya dikembalikan apa adanya.
     */
    public static function input(mixed $value): mixed
    {
        return is_string($value) ? (string) preg_replace('/^rp|[\s.,]/i', '', trim($value)) : $value;
    }
}
