<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\Member;
use App\Domain\Promotion\Discounts;
use App\Domain\Promotion\LoyaltyTier;
use App\Http\Api\Mobile\Requests\Account\UpdateProfileRequest;
use App\Http\Api\Mobile\Resources\MemberResource;
use App\Http\Api\Mobile\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Profil member yang masuk dan diskon tamu berulangnya (docs/mobile/KONTRAK-API.md §4.4.6). Tidak ada ID di alamat,
 * jadi member tidak bisa membuka atau mengubah akun member lain.
 */
final class ProfileController
{
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::ok(MemberResource::member(self::member($request)));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $member = $request->member();
        $member->forceFill($request->changes())->save();

        return ApiResponse::ok(MemberResource::member($member));
    }

    /**
     * Jumlah menginap lunas dan tingkat diskon tamu berulang (keputusan M-01). Tingkat yang berlaku dihitung Discounts,
     * sama dengan quote booking; tingkat berikutnya adalah tingkat aktif terdekat yang belum tercapai.
     */
    public function loyalty(Request $request, Discounts $discounts): JsonResponse
    {
        // Dasar 1 rupiah: yang dipakai hanya jumlah menginap dan tingkatnya, bukan besar potongannya.
        $check = $discounts->loyalty(self::member($request), 1);

        $next = LoyaltyTier::query()
            ->where('is_active', true)
            ->where('min_paid_stays', '>', $check->paidStays)
            ->orderBy('min_paid_stays')
            ->first();

        return ApiResponse::ok(MemberResource::loyalty($check, $next));
    }

    private static function member(Request $request): Member
    {
        /** @var Member $member */
        $member = $request->user('mobile');

        return $member;
    }
}
