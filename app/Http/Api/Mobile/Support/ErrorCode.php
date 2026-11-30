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

    public function status(): int
    {
        return match ($this) {
            self::ValidationFailed => 422,
            self::Unauthenticated => 401,
            self::AccessKeyInvalid, self::Forbidden => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::RateLimited => 429,
            self::BadRequest => 400,
            self::ServerError => 500,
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
