<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Foundation\Vite;

/**
 * Content-Security-Policy untuk jawaban HTML (middleware SecurityHeaders).
 *
 * Skrip, gaya, gambar, font, dan sambungan hanya boleh dari situs sendiri. Pengecualiannya dua:
 * - widget Turnstile dari Cloudflare di halaman pendaftaran member, yang butuh skrip dan bingkai dari
 *   challenges.cloudflare.com (dokumentasi Turnstile, "Content Security Policy");
 * - blok <style> @font-face yang disisipkan Vite lewat @fonts di tata letak situs. Blok itu diberi nonce yang dibuat
 *   baru di setiap request, dan style-src hanya mengizinkan nonce itu.
 * Selain itu view tidak boleh memuat JavaScript atau gaya inline; tes ContentSecurityPolicyTest menjaganya.
 *
 * form-action sengaja tidak dibatasi: checkout mengalihkan browser ke halaman pembayaran Doku setelah formulirnya
 * dikirim, dan Chrome menerapkan form-action juga pada pengalihan itu.
 */
final readonly class ContentSecurityPolicy
{
    public const string ENFORCE = 'enforce';

    public const string REPORT_ONLY = 'report-only';

    public const string OFF = 'off';

    private const string TURNSTILE = 'https://challenges.cloudflare.com';

    /** @var array<string, list<string>> */
    private const array DIRECTIVES = [
        'default-src' => ["'self'"],
        'script-src' => ["'self'", self::TURNSTILE],
        'style-src' => ["'self'"],
        'img-src' => ["'self'"],
        'font-src' => ["'self'"],
        'connect-src' => ["'self'"],
        'frame-src' => [self::TURNSTILE],
        'object-src' => ["'none'"],
        'base-uri' => ["'self'"],
        'frame-ancestors' => ["'self'"],
    ];

    public function __construct(private Vite $vite) {}

    /**
     * Nama header menurut site.csp, atau null bila CSP tidak dipasang: dimatikan, atau server Vite sedang berjalan di
     * luar produksi (npm run dev). Server Vite memuat skrip dan gaya dari alamatnya sendiri dan menyisipkan gaya inline,
     * jadi CSP diperiksa dengan aset hasil build. Mode yang tidak dikenal dianggap enforce, supaya salah ketik tidak
     * mematikan perlindungan.
     */
    public function header(): ?string
    {
        if ($this->vite->isRunningHot() && ! app()->isProduction()) {
            return null;
        }

        return match (config('site.csp')) {
            self::OFF => null,
            self::REPORT_ONLY => 'Content-Security-Policy-Report-Only',
            default => 'Content-Security-Policy',
        };
    }

    /**
     * Membuat nonce baru untuk request ini. Harus dipanggil sebelum halaman dirender, karena Vite memasangnya di tag
     * yang ia render, termasuk blok <style> font.
     */
    public function useNonce(): void
    {
        $this->vite->useCspNonce();
    }

    public function value(): string
    {
        $directives = self::DIRECTIVES;
        $nonce = $this->vite->cspNonce();

        if ($nonce !== null) {
            $directives['style-src'][] = "'nonce-".$nonce."'";
        }

        return implode('; ', array_map(
            static fn (string $directive, array $sources): string => $directive.' '.implode(' ', $sources),
            array_keys($directives),
            $directives,
        ));
    }
}
