<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bahasa jawaban API dari header Accept-Language: teks dua bahasa hotel dan pesan galat. Aplikasi tidak punya sesi seperti
 * situs, jadi bahasanya dikirim di setiap request. Seperti SetLocale di situs, bahasa hanya diganti bila diminta dan
 * didukung (config site.locales, dicocokkan menurut bahasa utamanya, jadi en-US berarti en); selain itu bahasa bawaan
 * situs (APP_LOCALE) yang dipakai.
 */
final class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys((array) config('site.locales'));

        // Urut menurut prioritas di header; Symfony menulisnya seperti en_US.
        foreach ($request->getLanguages() as $language) {
            $primary = strtolower(explode('_', str_replace('-', '_', $language))[0]);
            if (in_array($primary, $supported, true)) {
                app()->setLocale($primary);
                break;
            }
        }

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());
        $response->setVary('Accept-Language', false);

        return $response;
    }
}
