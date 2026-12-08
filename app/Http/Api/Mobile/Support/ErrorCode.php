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

    // Pemesanan dan pembayaran (KONTRAK-API.md §5.7).
    case EmailNotVerified = 'EMAIL_NOT_VERIFIED';
    case RoomUnavailable = 'ROOM_UNAVAILABLE';
    case ExtrabedUnavailable = 'EXTRABED_UNAVAILABLE';
    case ExtrabedNotAllowed = 'EXTRABED_NOT_ALLOWED';
    case PromoCodeRejected = 'PROMO_CODE_REJECTED';
    case PriceChanged = 'PRICE_CHANGED';
    case IdempotencyKeyReused = 'IDEMPOTENCY_KEY_REUSED';
    case RequestInProgress = 'REQUEST_IN_PROGRESS';
    case PaymentProviderUnavailable = 'PAYMENT_PROVIDER_UNAVAILABLE';
    case PaymentNotConfigured = 'PAYMENT_NOT_CONFIGURED';

    // Ulasan (KONTRAK-API.md §6.4).
    case ReviewNotAllowed = 'REVIEW_NOT_ALLOWED';
    case ReviewAlreadySubmitted = 'REVIEW_ALREADY_SUBMITTED';

    // Hapus akun (KONTRAK-API.md §7.4).
    case AccountHasActiveBookings = 'ACCOUNT_HAS_ACTIVE_BOOKINGS';

    public function status(): int
    {
        return match ($this) {
            self::ValidationFailed, self::CodeInvalid, self::CodeExpired, self::ExtrabedNotAllowed,
            self::PromoCodeRejected, self::IdempotencyKeyReused => 422,
            self::Unauthenticated, self::InvalidCredentials, self::GoogleTokenInvalid => 401,
            self::AccessKeyInvalid, self::Forbidden, self::GoogleEmailUnverified, self::AccountUnavailable,
            self::EmailNotVerified => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::EmailAlreadyVerified, self::RoomUnavailable, self::ExtrabedUnavailable, self::PriceChanged,
            self::RequestInProgress, self::ReviewNotAllowed, self::ReviewAlreadySubmitted,
            self::AccountHasActiveBookings => 409,
            self::RateLimited => 429,
            self::BadRequest => 400,
            self::ServerError => 500,
            self::ProviderUnavailable, self::PaymentProviderUnavailable => 502,
            self::MobileApiDisabled, self::ServiceUnavailable, self::PaymentNotConfigured => 503,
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
