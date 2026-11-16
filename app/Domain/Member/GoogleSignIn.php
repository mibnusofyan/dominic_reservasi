<?php

declare(strict_types=1);

namespace App\Domain\Member;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Menentukan member untuk akun Google yang baru saja login (matriks fitur B-03).
 *
 * 1. ID Google yang sudah tertaut, termasuk tautan hasil impor, langsung dipakai.
 * 2. Bila belum tertaut, akun Google ditautkan ke member yang emailnya sama dengan email yang sudah
 *    diverifikasi Google. Ini juga menyelesaikan ID Google yang di sistem lama tercatat di beberapa member
 *    dan sengaja tidak ditautkan saat impor.
 * 3. Bila tidak ada, dibuat member baru yang emailnya langsung terverifikasi, tanpa password.
 *
 * Bila member yang cocok belum pernah memverifikasi emailnya, password yang dibuat saat pendaftaran dihapus
 * ketika akun Google ditautkan. Password itu belum terbukti milik pemilik email; tanpa langkah ini, orang yang
 * mendaftar dengan email orang lain bisa tetap masuk ke akun yang kini terverifikasi.
 */
final class GoogleSignIn
{
    public const string PROVIDER = 'google';

    public function resolve(SocialiteUser $google): Member|GoogleSignInFailure
    {
        $googleId = trim((string) $google->getId());

        if ($googleId === '') {
            return GoogleSignInFailure::Failed;
        }

        $account = MemberSocialAccount::query()
            ->where('provider', self::PROVIDER)
            ->where('provider_user_id', $googleId)
            ->first();

        if ($account !== null) {
            $member = Member::query()->withTrashed()->find($account->member_id);

            return $member === null || $member->trashed() ? GoogleSignInFailure::Unavailable : $member;
        }

        $email = strtolower(trim((string) $google->getEmail()));

        if ($email === '' || ! $this->emailIsVerified($google)) {
            return GoogleSignInFailure::Unverified;
        }

        $member = Member::query()->withTrashed()->where('email', $email)->first();

        if ($member?->trashed()) {
            return GoogleSignInFailure::Unavailable;
        }

        return DB::transaction(function () use ($member, $google, $email, $googleId): Member {
            if ($member === null) {
                [$firstName, $lastName] = $this->names($google, $email);

                $member = Member::query()->create([
                    'email' => $email,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'avatar_url' => $google->getAvatar(),
                    'email_verified_at' => now(),
                    'accepts_marketing' => false,
                    'joined_at' => today(),
                ]);
            } elseif (! $member->hasVerifiedEmail()) {
                $member->forceFill([
                    'password' => null,
                    'legacy_password' => null,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => now(),
                ])->save();
            }

            $member->socialAccounts()->create([
                'provider' => self::PROVIDER,
                'provider_user_id' => $googleId,
            ]);

            return $member;
        });
    }

    /**
     * Google menandai email yang sudah diverifikasinya dengan email_verified (OpenID Connect).
     */
    private function emailIsVerified(SocialiteUser $google): bool
    {
        $raw = method_exists($google, 'getRaw') ? (array) $google->getRaw() : [];

        return filter_var($raw['email_verified'] ?? $raw['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Nama depan dan belakang dari akun Google, dipotong sesuai panjang kolom.
     *
     * @return array{0: string, 1: string|null}
     */
    private function names(SocialiteUser $google, string $email): array
    {
        $raw = method_exists($google, 'getRaw') ? (array) $google->getRaw() : [];
        $first = trim((string) ($raw['given_name'] ?? ''));
        $last = trim((string) ($raw['family_name'] ?? ''));

        if ($first === '') {
            $parts = preg_split('/\s+/', trim((string) $google->getName()), 2) ?: [];
            $first = $parts[0] ?? '';
            $last = $last !== '' ? $last : ($parts[1] ?? '');
        }

        if ($first === '') {
            $first = Str::before($email, '@');
        }

        return [mb_substr($first, 0, 50), $last === '' ? null : mb_substr($last, 0, 100)];
    }
}
