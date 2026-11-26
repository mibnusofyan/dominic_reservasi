<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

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
 *
 * Berkas statis (gambar, CSS, JS) dilayani web server tanpa melewati aplikasi, jadi tidak mendapat header ini.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        $maxAge = (int) config('site.hsts_max_age');

        if ($maxAge > 0 && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.$maxAge);
        }

        return $response;
    }
}
