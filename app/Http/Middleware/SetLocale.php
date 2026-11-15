<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memakai bahasa yang dipilih pengunjung (disimpan di sesi). Tanpa pilihan, bahasa bawaan dipakai.
 */
final class SetLocale
{
    public const string SESSION_KEY = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (is_string($locale) && array_key_exists($locale, (array) config('site.locales'))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
