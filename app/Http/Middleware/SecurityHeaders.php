<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ContentSecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Header keamanan untuk setiap jawaban aplikasi. Situs lama tidak mengirim satu pun (CEK-PRODUKSI.md §1).
 *
 * - nosniff: browser memakai jenis isi yang dikirim server dan tidak menebaknya sendiri.
 * - SAMEORIGIN: halaman hanya boleh dibingkai halaman dari asal yang sama, jadi situs lain tidak bisa memasang halaman
 *   ini di bingkai tersembunyi untuk menjebak pengunjung menekan tombolnya (clickjacking).
 * - strict-origin-when-cross-origin: ke situs lain hanya asal halaman yang terkirim sebagai Referer, bukan alamat
 *   lengkapnya, jadi tanda tangan dan token di alamat (tautan invoice, ulasan, reset password) tidak ikut terkirim.
 * - HSTS: setelah membuka situs lewat HTTPS, browser hanya memakai HTTPS untuk host itu selama masa di config/site.php.
 *   Hanya dikirim lewat HTTPS, karena browser mengabaikannya di HTTP. Di belakang Cloudflare, skema HTTPS terbaca
 *   lewat proxy yang dipercaya (config/trustedproxy.php).
 * - Content-Security-Policy, hanya di jawaban HTML (App\Support\ContentSecurityPolicy). PDF invoice, JSON, dan berkas
 *   lain tidak memerlukannya.
 *
 * Berkas statis (gambar, CSS, JS) dilayani web server tanpa melewati aplikasi, jadi tidak mendapat header ini.
 */
final class SecurityHeaders
{
    public function __construct(private readonly ContentSecurityPolicy $csp) {}

    public function handle(Request $request, Closure $next): Response
    {
        $header = $this->csp->header();

        // Nonce dibuat sebelum halaman dirender, supaya Vite memasangnya di blok <style> font (@fonts).
        if ($header !== null) {
            $this->csp->useNonce();
        }

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        $maxAge = (int) config('site.hsts_max_age');

        if ($maxAge > 0 && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.$maxAge);
        }

        if ($header !== null && $this->isHtml($response) && ! $this->isDebugErrorPage($response)) {
            $response->headers->set($header, $this->csp->value());
        }

        return $response;
    }

    /**
     * Jawaban HTML, menurut Content-Type yang sudah diisi router atau penangan galat sebelum sampai di middleware ini.
     */
    private function isHtml(Response $response): bool
    {
        return str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
    }

    /**
     * Halaman galat debug Laravel (APP_DEBUG=true, untuk galat selain galat HTTP) memakai skrip dan gaya inline, jadi
     * tidak diberi CSP. Halaman galat biasa, seperti 404 atau 500 tanpa debug, tetap diberi.
     */
    private function isDebugErrorPage(Response $response): bool
    {
        return $response instanceof IlluminateResponse
            && $response->exception !== null
            && ! $response->exception instanceof HttpExceptionInterface
            && config()->boolean('app.debug');
    }
}
