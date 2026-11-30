<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use App\Support\PlainText;

/**
 * Teks untuk aplikasi (KONTRAK-API.md §3.1). API selalu mengirim teks biasa, dengan aturan yang sama seperti situs
 * (PlainText): HTML dari editor sistem lama dibuang, batas paragraf menjadi baris baru. Teks kosong dikirim sebagai null.
 */
final class Text
{
    /** Panjang ringkasan di kartu, sama dengan potongan daftar acara situs. */
    public const int SUMMARY_LENGTH = 140;

    /**
     * Teks panjang yang mungkin berisi HTML: deskripsi kamar, paket, promo, fasilitas, isi acara.
     */
    public static function plain(?string $html): ?string
    {
        return self::orNull(PlainText::fromHtml($html));
    }

    /**
     * Ringkasan satu baris untuk kartu, paling panjang SUMMARY_LENGTH karakter ditambah "...".
     */
    public static function summary(?string $html): ?string
    {
        return self::orNull(PlainText::excerpt($html, self::SUMMARY_LENGTH));
    }

    /**
     * Teks yang ditulis tanpa editor, seperti nomor telepon, komentar ulasan, dan balasan hotel: hanya dirapikan.
     */
    public static function trimmed(?string $text): ?string
    {
        return self::orNull(trim((string) $text));
    }

    /**
     * Alamat web http(s); nilai lain, seperti "-" atau skema "javascript:", menjadi null.
     */
    public static function url(?string $url): ?string
    {
        $url = trim((string) $url);

        return preg_match('#^https?://\S+$#i', $url) === 1 ? $url : null;
    }

    /**
     * Akhir baris dari data lama (CRLF) diseragamkan menjadi LF.
     */
    private static function orNull(string $text): ?string
    {
        return $text === '' ? null : str_replace(["\r\n", "\r"], "\n", $text);
    }
}
