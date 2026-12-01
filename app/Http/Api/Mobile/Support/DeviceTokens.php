<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use App\Domain\Member\Member;
use App\Http\Api\Mobile\Resources\MemberResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Token Bearer aplikasi per perangkat (keputusan M-08, docs/mobile/KONTRAK-API.md §4.1). Token Sanctum dengan nama sama
 * dengan device_id, sehingga setiap member hanya punya satu token per perangkat. Berlaku 30 hari sejak diterbitkan dan
 * ditolak bila 14 hari tidak dipakai.
 */
final class DeviceTokens
{
    public const int TTL_DAYS = 30;

    public const int IDLE_DAYS = 14;

    /**
     * Menerbitkan token untuk perangkat ini; token lama perangkat yang sama dihapus.
     */
    public function issue(Member $member, string $deviceId): NewAccessToken
    {
        return DB::transaction(function () use ($member, $deviceId): NewAccessToken {
            $member->tokens()->where('name', $deviceId)->delete();

            return $member->createToken($deviceId, ['*'], now()->addDays(self::TTL_DAYS));
        });
    }

    /**
     * Menerbitkan token untuk perangkat ini dan menjawab dengan AuthSession (KONTRAK-API.md §4.2).
     *
     * @param  array<string, mixed>  $meta
     */
    public function signIn(Member $member, string $deviceId, int $status = 200, array $meta = []): JsonResponse
    {
        return ApiResponse::ok(MemberResource::session($this->issue($member, $deviceId), $member), $meta, $status);
    }

    /**
     * Menghapus semua token member, misalnya setelah reset password.
     */
    public function revokeAll(Member $member): void
    {
        $member->tokens()->delete();
    }

    /**
     * Menghapus token perangkat lain; token yang dipakai permintaan ini tetap berlaku. Hanya untuk permintaan ber-token.
     */
    public function revokeOthers(Member $member): void
    {
        $member->tokens()->whereKeyNot($member->currentAccessToken()->getKey())->delete();
    }

    /**
     * Syarat tambahan token di samping masa berlaku Sanctum (Sanctum::authenticateAccessTokensUsing, AppServiceProvider):
     * token yang 14 hari tidak dipakai ditolak. Waktu pemakaian terakhir dibaca sebelum Sanctum memperbaruinya.
     */
    public static function isUsable(PersonalAccessToken $token, bool $isValid): bool
    {
        $lastUsed = $token->last_used_at ?? $token->created_at;

        return $isValid && $lastUsed !== null && $lastUsed->greaterThan(now()->subDays(self::IDLE_DAYS));
    }
}
