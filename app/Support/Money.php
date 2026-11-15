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
}
