<?php

declare(strict_types=1);

namespace App\Domain\Member;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use SensitiveParameter;

/**
 * Penyedia akun member yang juga menerima password dari sistem lama.
 *
 * Sistem lama menyimpan password member sebagai MD5 tanpa garam (kolom legacy_password). Password itu tetap
 * bisa dipakai untuk masuk. Begitu berhasil masuk, password di-hash ulang dengan algoritma aplikasi dan MD5-nya
 * dikosongkan, sehingga MD5 hanya bertahan untuk member yang belum pernah masuk ke sistem baru.
 */
final class MemberUserProvider extends EloquentUserProvider
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    public function validateCredentials(Authenticatable $user, #[SensitiveParameter] array $credentials): bool
    {
        if (! $user instanceof Member || ! $this->usesLegacyPassword($user)) {
            return parent::validateCredentials($user, $credentials);
        }

        $password = $credentials['password'] ?? null;

        return is_string($password) && hash_equals(strtolower((string) $user->legacy_password), md5($password));
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function rehashPasswordIfRequired(Authenticatable $user, #[SensitiveParameter] array $credentials, bool $force = false): void
    {
        if ($user instanceof Member && $user->legacy_password !== null) {
            $user->forceFill([
                'password' => $this->hasher->make((string) $credentials['password']),
                'legacy_password' => null,
            ])->save();

            return;
        }

        parent::rehashPasswordIfRequired($user, $credentials, $force);
    }

    /**
     * Member lama yang belum pernah masuk ke sistem baru hanya punya hash MD5.
     */
    private function usesLegacyPassword(Member $member): bool
    {
        return $member->legacy_password !== null && ($member->password === null || $member->password === '');
    }
}
