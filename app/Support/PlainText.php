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
    /**
     * Tag HTML yang dikenal, dengan atributnya, termasuk tag bernamespace dari Word seperti <o:p>. Tanda "<" lain,
     * misalnya pada "anak <12 tahun", bukan tag.
     */
    private const string TAG = '</?(?:a|abbr|address|article|aside|b|big|blockquote|br|button|caption|center|cite|code|col|colgroup|dd|del|div|dl'
        .'|dt|em|embed|figcaption|figure|font|footer|form|h[1-6]|header|hr|i|iframe|img|input|ins|label|li|link|meta|nav|object|ol|option|p'
        .'|pre|q|s|script|section|select|small|span|strike|strong|style|sub|sup|table|tbody|td|textarea|tfoot|th|thead|tr|tt|u|ul'
        .'|[a-z]+:[a-z0-9]+)(?:\s[^<>]*)?/?>';

    /**
     * Teks hasil impor dari editor sistem lama sebagai teks biasa untuk disimpan, supaya form panel admin tidak
     * menampilkan tag HTML. Dipakai legacy:import dan migrasi yang membersihkan data yang sudah diimpor.
     *
     * Hanya teks yang berisi tag HTML yang diubah; teks lain dikembalikan apa adanya, termasuk baris barunya. Seperti di
     * browser, spasi dan baris baru di sumber HTML hanyalah spasi: baris baru berasal dari <br>, akhir butir daftar, dan
     * akhir paragraf (baris kosong). Entitas seperti "&nbsp;" dan "&amp;" diubah menjadi karakternya, kecuali yang akan
     * membentuk tag lagi (misalnya "&lt;b&gt;"), supaya hasilnya tidak bertag dan mengubahnya sekali lagi tidak mengubah
     * apa pun. Teks yang kosong setelah diubah menjadi null.
     */
    public static function fromLegacyHtml(?string $value): ?string
    {
        if ($value === null || preg_match('~<!--|'.self::TAG.'~i', $value) !== 1) {
            return $value;
        }

        $text = (string) preg_replace('~[ \t\r\n\f]+~', ' ', $value);
        $text = (string) preg_replace('~<!--.*?-->~s', '', $text);
        $text = (string) preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', '', $text);
        $text = (string) preg_replace('~<br\b[^<>]*>~i', "\n", $text);
        $text = (string) preg_replace('~</(?:li|tr|dt|dd)\s*>~i', "\n", $text);
        $text = (string) preg_replace('~</(?:p|div|h[1-6]|ul|ol|dl|table|blockquote|pre|address|article|section|header|footer)\s*>~i', "\n\n", $text);
        $text = (string) preg_replace('~'.self::TAG.'~i', '', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = (string) preg_replace('~ *\n *~', "\n", $text);
        $text = (string) preg_replace('~ {2,}~', ' ', $text);
        $text = trim((string) preg_replace("~\n{3,}~", "\n\n", $text));

        // Tag yang terbentuk dari entitas ditulis lagi sebagai entitas; situs tetap menampilkannya sebagai teks.
        $text = (string) preg_replace_callback('~<!--|'.self::TAG.'~i', static fn (array $match): string => htmlspecialchars($match[0], ENT_NOQUOTES, 'UTF-8'), $text);

        return $text === '' ? null : $text;
    }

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
