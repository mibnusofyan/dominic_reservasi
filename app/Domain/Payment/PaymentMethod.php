<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use Illuminate\Support\Facades\Lang;

/**
 * Nama metode bayar yang mudah dibaca untuk kode yang tersimpan di tagihan: kode kanal Doku (channel.id notifikasi,
 * misalnya QRIS_DOKU), kode sistem lama (va, cstore) atau fake untuk pembayaran tiruan. Hanya untuk tampilan: kode
 * yang tersimpan tidak diubah. Kode yang belum dikenal ditampilkan apa adanya.
 */
final class PaymentMethod
{
    /**
     * @param  string|null  $locale  bahasa label; kosong berarti bahasa yang sedang dipakai
     */
    public static function label(?string $code, ?string $locale = null): ?string
    {
        $code = trim((string) $code);

        if ($code === '') {
            return null;
        }

        $key = 'payment.methods.'.strtoupper($code);
        $label = Lang::has($key, $locale, false) ? Lang::get($key, [], $locale) : null;

        return is_string($label) ? $label : $code;
    }
}
