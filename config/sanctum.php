<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

/*
| Laravel Sanctum hanya dipakai untuk token Bearer aplikasi mobile (guard "mobile" di config/auth.php, keputusan M-08).
| Tidak ada SPA yang masuk lewat cookie, jadi tidak ada domain stateful dan tidak ada guard sesi yang diperiksa.
*/

return [
    /*
    | Domain SPA yang menerima autentikasi lewat cookie. Kosong: API mobile hanya menerima token.
    */
    'stateful' => [],

    /*
    | Guard sesi yang diperiksa sebelum token Bearer. Kosong, supaya member yang masuk di situs (guard "member") tidak
    | ikut dianggap masuk di API, dan API tidak pernah membuka sesi. Guard "web" bawaan Sanctum tidak ada di aplikasi ini.
    */
    'guard' => [],

    /*
    | Masa berlaku token diatur per token (kolom expires_at) saat token dibuat, bukan di sini.
    */
    'expiration' => null,

    /*
    | Awalan token baru, supaya token yang bocor ke repositori publik bisa dikenali pemindai rahasia.
    */
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
