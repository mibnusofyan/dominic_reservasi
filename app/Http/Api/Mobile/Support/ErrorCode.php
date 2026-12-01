<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

/**
 * Kode galat tetap API mobile (docs/mobile/KONTRAK-API.md §1.4). Aplikasi bercabang menurut kode ini, bukan menurut
 * pesannya; pesannya mengikuti bahasa permintaan (lang/{id,en}/mobile.php).
 */
enum ErrorCode: string
{
    case ValidationFailed = 'VALIDATION_FAILED';
    case Unauthenticated = 'UNAUTHENTICATED';
    /** Kunci akses staging (header X-Api-Key) tidak ada atau salah. Bukan 401, supaya aplikasi tidak mengakhiri sesi. */
    case AccessKeyInvalid = 'ACCESS_KEY_INVALID';
    case Forbidden = 'FORBIDDEN';
    case NotFound = 'NOT_FOUND';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case RateLimited = 'RATE_LIMITED';
    /** Galat permintaan lain yang tidak punya kode sendiri; status HTTP aslinya dipertahankan. */
    case BadRequest = 'BAD_REQUEST';
    case ServerError = 'SERVER_ERROR';
    case MobileApiDisabled = 'MOBILE_API_DISABLED';
    case ServiceUnavailable = 'SERVICE_UNAVAILABLE';

    // Akun (KONTRAK-API.md §4.6).
    case InvalidCredentials = 'INVALID_CREDENTIALS';
    case GoogleTokenInvalid = 'GOOGLE_TOKEN_INVALID';
    case GoogleEmailUnverified = 'GOOGLE_EMAIL_UNVERIFIED';
    case AccountUnavailable = 'ACCOUNT_UNAVAILABLE';
    case EmailAlreadyVerified = 'EMAIL_ALREADY_VERIFIED';
    case CodeInvalid = 'CODE_INVALID';
    case CodeExpired = 'CODE_EXPIRED';
    case ProviderUnavailable = 'PROVIDER_UNAVAILABLE';

    public function status(): int
    {
        return match ($this) {
            self::ValidationFailed, self::CodeInvalid, self::CodeExpired => 422,
            self::Unauthenticated, self::InvalidCredentials, self::GoogleTokenInvalid => 401,
            self::AccessKeyInvalid, self::Forbidden, self::GoogleEmailUnverified, self::AccountUnavailable => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::EmailAlreadyVerified => 409,
            self::RateLimited => 429,
            self::BadRequest => 400,
            self::ServerError => 500,
            self::ProviderUnavailable => 502,
            self::MobileApiDisabled, self::ServiceUnavailable => 503,
        };
    }

    /**
     * Pesan bawaan dalam bahasa yang sedang dipakai.
     */
    public function message(): string
    {
        return __('mobile.errors.'.$this->value);
    }
}
