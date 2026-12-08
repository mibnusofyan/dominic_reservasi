<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use App\Domain\Member\AuthCodeFailure;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\MemberAuthCodes;

/**
 * Galat kode email yang dipakai beberapa endpoint akun (docs/mobile/KONTRAK-API.md §4.4.4 dan §4.6).
 */
final class AccountErrors
{
    /**
     * CODE_INVALID dengan pesan di fields.code, atau CODE_EXPIRED.
     */
    public static function code(AuthCodeFailure $failure): ApiError
    {
        return match ($failure) {
            AuthCodeFailure::Invalid => new ApiError(ErrorCode::CodeInvalid, fields: ['code' => [ErrorCode::CodeInvalid->message()]]),
            AuthCodeFailure::Expired => new ApiError(ErrorCode::CodeExpired),
        };
    }

    /**
     * 409 ACCOUNT_HAS_ACTIVE_BOOKINGS dengan kode booking yang menahan penghapusan akun (§7.4).
     *
     * @param  list<string>  $bookingCodes
     */
    public static function activeBookings(array $bookingCodes): ApiError
    {
        return new ApiError(ErrorCode::AccountHasActiveBookings, details: ['booking_codes' => $bookingCodes]);
    }

    /**
     * 429 RATE_LIMITED dengan Retry-After bila kode baru untuk tujuan dan email ini belum boleh diminta. Diperiksa sebelum
     * apa pun dikirim, dan berlaku sama untuk email terdaftar maupun tidak.
     */
    public static function ensureCanSend(MemberAuthCodes $codes, AuthCodePurpose $purpose, string $email): void
    {
        $availableAt = $codes->availableAt($purpose, $email);

        if ($availableAt === null) {
            return;
        }

        $seconds = max(1, (int) ceil(now()->diffInSeconds($availableAt)));

        throw new ApiError(
            ErrorCode::RateLimited,
            trans_choice('mobile.account.code_cooldown', $seconds, ['seconds' => $seconds]),
            headers: ['Retry-After' => (string) $seconds],
        );
    }
}
