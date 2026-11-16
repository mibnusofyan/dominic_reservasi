<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pemeriksaan token Cloudflare Turnstile di server (siteverify).
 *
 * Token berlaku lima menit dan hanya bisa diperiksa satu kali. Bila kunci rahasia belum diatur atau Cloudflare
 * tidak bisa dihubungi, hasilnya "tidak tersedia" dan formulir ditolak: lebih baik pendaftaran tertunda
 * daripada pelindung bot diam-diam tidak bekerja.
 */
final class Turnstile
{
    /** Nama isian yang ditambahkan widget Turnstile ke formulir. */
    public const string FIELD = 'cf-turnstile-response';

    /** Panjang token paling panjang menurut dokumentasi Cloudflare. */
    private const int MAX_TOKEN_LENGTH = 2048;

    public static function verify(string $token): TurnstileResult
    {
        if ($token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return TurnstileResult::Failed;
        }

        $secret = config('services.turnstile.secret_key');

        if (! is_string($secret) || $secret === '') {
            Log::error('Kunci rahasia Turnstile belum diatur, jadi formulir yang dilindunginya ditolak.');

            return TurnstileResult::Unavailable;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(10)
                ->post((string) config('services.turnstile.verify_url'), [
                    'secret' => $secret,
                    'response' => $token,
                ]);
        } catch (ConnectionException) {
            return TurnstileResult::Unavailable;
        }

        if ($response->serverError()) {
            return TurnstileResult::Unavailable;
        }

        return $response->successful() && $response->json('success') === true
            ? TurnstileResult::Passed
            : TurnstileResult::Failed;
    }
}
