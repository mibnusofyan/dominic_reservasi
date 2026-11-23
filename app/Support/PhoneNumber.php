<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Nomor telepon: tautan tel: dan WhatsApp untuk nomor hotel, dan pencarian telepon tamu di panel admin.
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

    /**
     * Bentuk angka telepon untuk pencarian di panel admin: kata kunci tanpa spasi dan tanda baca, dengan awalan 0 maupun
     * 62. Kosong bila kata kuncinya bukan nomor telepon, supaya kode booking yang memuat angka tidak ikut dicocokkan
     * sebagai telepon.
     *
     * @return list<string>
     */
    public static function searchVariants(string $keyword): array
    {
        $digits = (string) preg_replace('/\D+/', '', $keyword);

        if (strlen($digits) < 6 || preg_match('/^[\d\s().+-]+$/', $keyword) !== 1) {
            return [];
        }

        return match (true) {
            str_starts_with($digits, '62') => [$digits, '0'.substr($digits, 2)],
            str_starts_with($digits, '0') => [$digits, '62'.substr($digits, 1)],
            default => [$digits],
        };
    }

    /**
     * Ekspresi SQL yang membuang spasi dan tanda baca dari kolom telepon, untuk dicocokkan dengan searchVariants().
     * Nama kolomnya harus ditulis di kode, tidak pernah dari isian pengguna.
     *
     * @param  literal-string  $column
     * @return literal-string
     */
    public static function digitsSql(string $column): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '+', ''), '.', ''), '(', ''), ')', '')";
    }
}
