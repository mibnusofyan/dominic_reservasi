<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jawaban akun tidak boleh disimpan cache mana pun, termasuk proxy dan CDN, karena memuat data pribadi dan token
 * (docs/mobile/KONTRAK-API.md §4.1). Berlaku untuk semua metode, juga jawaban galat.
 */
final class PreventCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
