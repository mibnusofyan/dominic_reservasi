<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Teks dari editor sistem lama berisi HTML. Situs menampilkannya sebagai teks biasa yang di-escape,
 * dengan batas paragraf dan baris dipertahankan sebagai baris baru (ditampilkan dengan whitespace-pre-line).
 * Dengan begitu tidak ada HTML dari database yang dijalankan di browser.
 */
final class PlainText
{
    public static function fromHtml(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $text = (string) preg_replace('~<\s*br\s*/?\s*>~i', "\n", $html);
        $text = (string) preg_replace('~</\s*(p|div|li|h[1-6]|tr)\s*>~i', "\n\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = (string) preg_replace("~[ \t]+\n~", "\n", $text);
        $text = (string) preg_replace("~\n{3,}~", "\n\n", $text);

        return trim($text);
    }

    /**
     * Potongan pendek dalam satu baris, untuk kartu dan meta description.
     */
    public static function excerpt(?string $html, int $limit): string
    {
        return Str::limit((string) preg_replace('~\s+~u', ' ', self::fromHtml($html)), $limit);
    }
}
