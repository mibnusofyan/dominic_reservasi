<?php

declare(strict_types=1);

namespace App\Domain\Member;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Two\User as SocialiteUser;
use SensitiveParameter;
use Throwable;
use UnexpectedValueException;

/**
 * Memeriksa ID token Google dari aplikasi mobile (docs/mobile/KONTRAK-API.md §4.4.2) lalu mengubahnya menjadi pengguna
 * Socialite, supaya GoogleSignIn menentukan member dengan cara yang sama seperti login Google di situs.
 *
 * Tanda tangan diperiksa dengan kunci publik Google, yang disimpan di cache sesuai Cache-Control jawabannya; lalu penerima
 * (aud), penerbit, masa berlaku, dan sub. Endpoint tokeninfo Google tidak dipakai, karena menurut dokumentasinya hanya untuk
 * debugging. email_verified tidak diperiksa di sini, melainkan oleh GoogleSignIn seperti di situs: akun Google yang sudah
 * tertaut tetap bisa masuk.
 */
final class GoogleIdToken
{
    private const array ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    private const string CACHE_KEY = 'mobile:google:certs';

    /** Toleransi selisih jam server dan Google untuk iat, nbf, dan exp. */
    private const int LEEWAY_SECONDS = 60;

    public function verify(#[SensitiveParameter] string $idToken): SocialiteUser|GoogleIdTokenFailure
    {
        /** @var list<string> $clientIds */
        $clientIds = config('mobile.google.client_ids', []);

        if ($clientIds === []) {
            return GoogleIdTokenFailure::NotConfigured;
        }

        $claims = $this->decode($idToken);

        if ($claims instanceof GoogleIdTokenFailure) {
            return $claims;
        }

        $subject = $claims['sub'] ?? null;
        $valid = array_intersect((array) ($claims['aud'] ?? []), $clientIds) !== []
            && in_array($claims['iss'] ?? null, self::ISSUERS, true)
            && is_numeric($claims['exp'] ?? null)
            && is_string($subject) && trim($subject) !== '';

        if (! $valid) {
            return GoogleIdTokenFailure::Invalid;
        }

        $text = static fn (string $key): ?string => is_string($claims[$key] ?? null) && trim($claims[$key]) !== ''
            ? trim($claims[$key])
            : null;

        return (new SocialiteUser)->setRaw($claims)->map([
            'id' => trim($subject),
            'nickname' => null,
            'name' => $text('name'),
            'email' => $text('email'),
            'avatar' => $text('picture'),
        ]);
    }

    /**
     * Isi token yang tanda tangan dan masa berlakunya sah.
     *
     * @return array<string, mixed>|GoogleIdTokenFailure
     */
    private function decode(#[SensitiveParameter] string $idToken): array|GoogleIdTokenFailure
    {
        $keys = $this->keys(refresh: false);

        if ($keys === null) {
            return GoogleIdTokenFailure::Unreachable;
        }

        // Masa berlaku dibandingkan dengan jam aplikasi, bukan time() langsung.
        [$previousLeeway, $previousTimestamp] = [JWT::$leeway, JWT::$timestamp];
        JWT::$leeway = self::LEEWAY_SECONDS;
        JWT::$timestamp = now()->getTimestamp();

        try {
            try {
                return (array) JWT::decode($idToken, JWK::parseKeySet($keys, 'RS256'));
            } catch (UnexpectedValueException $e) {
                // Google merotasi kuncinya: kid yang belum dikenal memicu pengambilan ulang, paling sering sekali per menit.
                if (! str_contains($e->getMessage(), '"kid" invalid') || ! Cache::add(self::CACHE_KEY.':refreshed', true, 60)) {
                    throw $e;
                }

                $keys = $this->keys(refresh: true);

                return $keys === null
                    ? GoogleIdTokenFailure::Unreachable
                    : (array) JWT::decode($idToken, JWK::parseKeySet($keys, 'RS256'));
            }
        } catch (Throwable) {
            return GoogleIdTokenFailure::Invalid;
        } finally {
            [JWT::$leeway, JWT::$timestamp] = [$previousLeeway, $previousTimestamp];
        }
    }

    /**
     * Kunci publik Google (JWKS), atau null bila tidak bisa diambil.
     *
     * @return array<string, mixed>|null
     */
    private function keys(bool $refresh): ?array
    {
        $cached = $refresh ? null : Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::timeout((int) config('mobile.google.timeout_seconds', 5))
                ->acceptJson()
                ->get((string) config('mobile.google.certs_url'))
                ->throw();
        } catch (ConnectionException|RequestException $e) {
            Log::warning('Kunci publik Google untuk login aplikasi tidak bisa diambil.', ['exception' => $e::class]);

            return null;
        }

        $keys = $response->json();

        if (! is_array($keys) || ! is_array($keys['keys'] ?? null)) {
            Log::warning('Jawaban kunci publik Google untuk login aplikasi tidak dikenali.');

            return null;
        }

        preg_match('/max-age=(\d+)/', (string) $response->header('Cache-Control'), $match);
        Cache::put(self::CACHE_KEY, $keys, min(86_400, max(60, (int) ($match[1] ?? 3_600))));

        /** @var array<string, mixed> $keys */
        return $keys;
    }
}
