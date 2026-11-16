<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * Pemeriksaan berkas unggahan sistem lama sebelum dibawa ke sistem baru.
 *
 * Unggahan di sistem lama tidak divalidasi (TL-10), dan database lamanya memuat nama berkas berekstensi ganda
 * yang lazim dipakai untuk menyelundupkan skrip PHP sebagai gambar, misalnya "foto.php.jpg". Berkas seperti itu,
 * dan berkas yang isinya bukan gambar, tidak dibawa.
 */
final class LegacyUpload
{
    /** Ekstensi yang bisa dijalankan web server, di posisi mana pun dalam nama berkas. */
    private const string EXECUTABLE = '/\.(?:php\d*|phtml|phar|pht|phps|cgi|pl|py|asp|aspx|jsp|sh|exe|htaccess)(?:\.|$)/i';

    /** Gambar yang dibawa: JPEG, PNG, GIF, dan WebP. */
    private const array IMAGE_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];

    /**
     * Nama berkas memuat ekstensi yang bisa dijalankan, misalnya "foto.php.jpg".
     */
    public static function hasExecutableName(string $file): bool
    {
        return preg_match(self::EXECUTABLE, $file) === 1;
    }

    /**
     * Isi berkas benar-benar gambar, bukan sekadar berekstensi gambar.
     */
    public static function isImage(string $path): bool
    {
        $info = @getimagesize($path);

        return $info !== false && in_array($info[2], self::IMAGE_TYPES, true);
    }
}
