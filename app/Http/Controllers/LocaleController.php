<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class LocaleController extends Controller
{
    /**
     * Menyimpan pilihan bahasa, lalu kembali ke halaman asal. Halaman asal hanya diikuti
     * bila berada di host yang sama, supaya tautan ini tidak bisa dipakai mengarahkan ke situs lain.
     */
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, (array) config('site.locales')), 404);

        $request->session()->put(SetLocale::SESSION_KEY, $locale);

        $previous = (string) url()->previous();

        return parse_url($previous, PHP_URL_HOST) === $request->getHost()
            ? redirect()->to($previous)
            : redirect()->route('home');
    }
}
