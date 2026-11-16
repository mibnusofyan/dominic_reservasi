<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Nomor telepon hotel untuk tautan tel: dan WhatsApp.
 *
 * Data lama menulis nomor dalam berbagai bentuk, misalnya "(0281) 6574888", "0858 5877 8888", dan
 * "6285782239999". Nomor yang diawali 0 dianggap nomor Indonesia; nomor lain dianggap sudah memuat kode negara.
 * Nomor tetap ditampilkan seperti yang ditulis hotel; hanya alamat tautannya yang diseragamkan.
 */
final class PhoneNumber
{
    /**
     * Nomor dalam format internasional tanpa tanda plus, misalnya 622816574888, atau null bila tidak ada angkanya.
     */
    public static function international(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';

        if ($digits === '') {
            return null;
        }

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }

    /**
     * Alamat tautan telepon, misalnya tel:+622816574888, supaya bisa dihubungi juga dari luar negeri.
     */
    public static function telUri(?string $number): ?string
    {
        $international = self::international($number);

        return $international === null ? null : 'tel:+'.$international;
    }

    /**
     * Alamat obrolan WhatsApp. wa.me hanya menerima nomor internasional tanpa angka 0 di depan.
     */
    public static function whatsappUrl(?string $number): ?string
    {
        $international = self::international($number);

        return $international === null ? null : 'https://wa.me/'.$international;
    }
}
