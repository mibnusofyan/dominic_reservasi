<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Resources;

use App\Domain\Member\Country;
use App\Domain\Member\GoogleSignIn;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCode;
use App\Domain\Member\MemberAuthCodes;
use App\Domain\Promotion\LoyaltyCheck;
use App\Domain\Promotion\LoyaltyTier;
use Laravel\Sanctum\NewAccessToken;

/**
 * Bentuk JSON akun (KONTRAK-API.md §4.2): Member, Country, AuthSession, PendingCode, dan Loyalty. Password, hash MD5,
 * dan token "ingat saya" tidak pernah dikirim.
 */
final class MemberResource
{
    /**
     * @return array<string, mixed>
     */
    public static function member(Member $member): array
    {
        $country = $member->country()->first();

        return [
            'id' => $member->id,
            'email' => $member->email,
            'email_verified' => $member->email_verified_at !== null,
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'phone' => $member->phone,
            'country' => $country === null ? null : self::country($country),
            'accepts_marketing' => (bool) $member->accepts_marketing,
            'has_password' => $member->hasPassword(),
            'google_linked' => $member->socialAccounts()->where('provider', GoogleSignIn::PROVIDER)->exists(),
            'member_since' => $member->joined_at?->toDateString(),
        ];
    }

    /**
     * @return array{id: int, iso2: string, name: string, phone_code: string}
     */
    public static function country(Country $country): array
    {
        return [
            'id' => (int) $country->getKey(),
            'iso2' => (string) $country->getAttribute('iso2'),
            'name' => (string) $country->getAttribute('name'),
            'phone_code' => (string) $country->getAttribute('phone_code'),
        ];
    }

    /**
     * Token perangkat yang baru diterbitkan beserta membernya. Teks token hanya dikirim sekali, di jawaban ini.
     *
     * @return array<string, mixed>
     */
    public static function session(NewAccessToken $token, Member $member): array
    {
        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'member' => self::member($member),
        ];
    }

    /**
     * Kode yang dikirim ke email. Bentuknya sama untuk email yang tidak menerima kode (MemberAuthCodes::decoy).
     *
     * @return array{email: string, expires_at: string, resend_available_at: string}
     */
    public static function pendingCode(MemberAuthCode $code): array
    {
        return [
            'email' => $code->email,
            'expires_at' => $code->expires_at->toIso8601String(),
            'resend_available_at' => MemberAuthCodes::resendAvailableAt($code)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function loyalty(LoyaltyCheck $check, ?LoyaltyTier $next): array
    {
        return [
            'paid_stays' => $check->paidStays,
            'tier' => $check->tier === null ? null : self::tier($check->tier),
            'next_tier' => $next === null ? null : self::tier($next),
            'stays_to_next_tier' => $next === null ? null : (int) $next->min_paid_stays - $check->paidStays,
        ];
    }

    /**
     * @return array{min_paid_stays: int, discount_percent: int, max_discount: int|null}
     */
    private static function tier(LoyaltyTier $tier): array
    {
        return [
            'min_paid_stays' => (int) $tier->min_paid_stays,
            'discount_percent' => (int) $tier->discount_percent,
            'max_discount' => $tier->max_discount === null ? null : (int) $tier->max_discount,
        ];
    }
}
