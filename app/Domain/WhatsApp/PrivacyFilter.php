<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Penyaring data pribadi sebelum teks tamu diteruskan ke Gemini atau disimpan sebagai riwayat percakapan.
 *
 * Penyaring bersifat heuristik dan sengaja berhati-hati: nomor panjang (telepon, NIK, kartu, rekening), email,
 * kata kunci identitas atau pembayaran yang disertai angka, kata sandi/OTP, serta perkenalan nama dan alamat pribadi.
 * Tanggal, jumlah, dan harga rupiah tidak dianggap data pribadi. Teks yang tertahan tidak dikirim ke Gemini dan tamu
 * diarahkan ke admin secara lokal.
 */
final class PrivacyFilter
{
    /** Pengganti teks tamu yang tertahan di riwayat percakapan. */
    public const string PLACEHOLDER = '[pesan berisi data pribadi, tidak diteruskan]';

    private const array PATTERNS = [
        'email' => '/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+/u',
        // Sepuluh angka atau lebih, boleh dipisah satu spasi, titik atau tanda hubung: telepon, NIK, kartu, rekening.
        'number' => '/\+?\d(?:[\s.\-]?\d){9,}/u',
        'credential' => '/\b(?:password|passwd|kata\s+sandi|kode\s+otp|otp|cvv|cvc|pin\s+atm|kode\s+verifikasi)\b/u',
        'identity' => '/\b(?:nik|ktp|paspor|passport|npwp|sim|rekening|rek|norek|kartu|card|va|virtual\s+account)\b\D{0,25}\d{3,}/u',
        'birth' => '/\b(?:tanggal|tgl)\s+lahir\b/u',
        'name' => '/\b(?:nama\s+(?:saya|aku|lengkap|tamu|pemesan)|atas\s+nama|saya\s+bernama|namaku)\b/u',
        'address' => '/\b(?:alamat\s+(?:saya|aku|rumah|kantor|lengkap\s+saya)|rumah\s+saya\s+di)\b/u',
    ];

    /** Jenis data pribadi pertama yang ditemukan, atau null bila teks aman diteruskan. */
    public function check(string $text): ?string
    {
        $text = mb_strtolower($text);
        // Tanggal dan harga dihapus dulu supaya "2026-12-12 2026-12-14" atau "Rp1.500.000" tidak terbaca sebagai nomor.
        $text = (string) preg_replace(['/\b\d{4}-\d{1,2}-\d{1,2}\b/u', '/\b\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}\b/u', '/\brp\.?\s?[\d.,]+/u'], ' ', $text);
        foreach (self::PATTERNS as $kind => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $kind;
            }
        }

        return null;
    }

    /** Teks yang aman disimpan di riwayat: teks asli, atau pengganti bila memuat data pribadi. */
    public function safe(string $text): string
    {
        return $this->check($text) === null ? $text : self::PLACEHOLDER;
    }
}
