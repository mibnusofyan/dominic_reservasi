<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memakai bahasa yang dipilih pengunjung (disimpan di sesi). Tanpa pilihan, bahasa bawaan dipakai.
 *
 * Situs lama memilih bahasa lewat parameter "?lang=". Alamat seperti itu menyimpan pilihannya di sesi,
 * lalu dialihkan permanen ke alamat yang sama tanpa parameter tersebut.
 */
final class SetLocale
{
    public const string SESSION_KEY = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locales = (array) config('site.locales');
        $legacy = $request->query('lang');

        if ($request->isMethod('GET') && $request->hasSession() && is_string($legacy) && array_key_exists($legacy, $locales)) {
            $request->session()->put(self::SESSION_KEY, $legacy);
            $query = Arr::except($request->query(), ['lang']);

            return redirect()->to($request->url().($query === [] ? '' : '?'.Arr::query($query)), 301);
        }

        $locale = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (is_string($locale) && array_key_exists($locale, $locales)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
