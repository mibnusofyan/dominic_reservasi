<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Hotel\HotelDomain;
use App\Domain\Member\GoogleSignIn;
use App\Domain\Member\GoogleSignInFailure;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Login Google untuk ketujuh domain dengan satu alamat callback di situs grup (keputusan Fase 1).
 *
 * Tombol di situs mana pun mencatat situs asal di sesi lalu mengarahkan ke Google; Google kembali ke
 * /google/callback di situs grup. Di produksi sesi berlaku untuk semua subdomain .dominicgroups.com, jadi
 * state OAuth dan situs asal terbaca lagi di sana, lalu member dikembalikan ke situs asalnya.
 */
final class GoogleLoginController extends Controller
{
    /** Kunci sesi untuk alamat situs asal. */
    public const string RETURN_KEY = 'google_login.return_to';

    public function redirect(Request $request): SymfonyRedirect
    {
        $request->session()->put(self::RETURN_KEY, url('/'));

        return Socialite::driver(GoogleSignIn::PROVIDER)->redirect();
    }

    public function callback(Request $request, GoogleSignIn $signIn): RedirectResponse
    {
        $origin = $this->origin($request->session()->pull(self::RETURN_KEY));

        if ($request->filled('error')) {
            return $this->fail($origin, GoogleSignInFailure::Cancelled);
        }

        try {
            $google = Socialite::driver(GoogleSignIn::PROVIDER)->user();
        } catch (Throwable $exception) {
            report($exception);

            return $this->fail($origin, GoogleSignInFailure::Failed);
        }

        $result = $signIn->resolve($google);

        if ($result instanceof GoogleSignInFailure) {
            return $this->fail($origin, $result);
        }

        Auth::guard('member')->login($result);

        // ID sesi diganti setelah masuk, supaya sesi yang dikenal pihak lain tidak ikut masuk.
        $request->session()->regenerate();

        return redirect()->intended($origin);
    }

    private function fail(string $origin, GoogleSignInFailure $failure): RedirectResponse
    {
        return redirect()->to($origin.'/login')->with('google_error', __('site.google.'.$failure->value));
    }

    /**
     * Situs asal yang tercatat di sesi, hanya bila host-nya salah satu situs ini; selain itu situs yang sedang
     * dibuka. Mencegah callback dipakai untuk mengalihkan ke situs lain.
     */
    private function origin(mixed $stored): string
    {
        $fallback = rtrim(url('/'), '/');

        if (! is_string($stored) || $stored === '') {
            return $fallback;
        }

        $host = strtolower((string) parse_url($stored, PHP_URL_HOST));
        $scheme = parse_url($stored, PHP_URL_SCHEME);

        /** @var list<string> $landingHosts */
        $landingHosts = config('tenancy.landing_hosts');
        $known = in_array($host, $landingHosts, true) || HotelDomain::query()->where('host', $host)->exists();

        return $known && in_array($scheme, ['http', 'https'], true) ? rtrim($stored, '/') : $fallback;
    }
}
