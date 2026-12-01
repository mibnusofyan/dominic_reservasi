<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\AuthCodeFailure;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCodes;
use App\Http\Api\Mobile\Requests\Account\EmailRequest;
use App\Http\Api\Mobile\Requests\Account\ResetPasswordRequest;
use App\Http\Api\Mobile\Requests\Account\UpdatePasswordRequest;
use App\Http\Api\Mobile\Resources\MemberResource;
use App\Http\Api\Mobile\Support\AccountErrors;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\DeviceTokens;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lupa password dengan kode email (keputusan M-06) dan ganti password (docs/mobile/KONTRAK-API.md §4.4.5 dan §4.4.7).
 * Akibatnya sama dengan halaman reset password dan profil situs.
 */
final class PasswordController
{
    public function __construct(
        private readonly MemberAuthCodes $codes,
        private readonly DeviceTokens $tokens,
    ) {}

    /**
     * Kode hanya dikirim bila email dipakai member yang tidak dihapus, tetapi jawabannya selalu sama, termasuk jeda kirim
     * ulangnya, supaya endpoint ini tidak bisa dipakai menebak email member.
     */
    public function forgot(EmailRequest $request): JsonResponse
    {
        $email = $request->email();

        AccountErrors::ensureCanSend($this->codes, AuthCodePurpose::ResetPassword, $email);

        $member = Member::query()->where('email', $email)->first();
        $code = $member === null
            ? $this->codes->decoy(AuthCodePurpose::ResetPassword, $email)
            : $this->codes->send(AuthCodePurpose::ResetPassword, $member);

        return ApiResponse::ok(MemberResource::pendingCode($code), status: 202);
    }

    /**
     * Seperti reset password situs: password baru, MD5 lama dihapus, sesi "ingat saya" diakhiri, dan email terverifikasi
     * karena kodenya dikirim ke email itu. Semua token aplikasi member dihapus; perangkat ini masuk lagi lewat Login.
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $code = $this->codes->consume(AuthCodePurpose::ResetPassword, $request->email(), $request->code());

        if ($code instanceof AuthCodeFailure) {
            throw AccountErrors::code($code);
        }

        $member = $this->codes->owner($code) ?? throw AccountErrors::code(AuthCodeFailure::Expired);

        DB::transaction(function () use ($member, $request): void {
            $member->forceFill([
                'password' => $request->password(),
                'legacy_password' => null,
                'remember_token' => Str::random(60),
                'email_verified_at' => $member->email_verified_at ?? now(),
            ])->save();

            $this->tokens->revokeAll($member);
        });

        event(new PasswordReset($member));

        return ApiResponse::ok(null);
    }

    /**
     * Mengganti password, atau membuat password pertama bagi member yang selama ini hanya masuk lewat Google. Token
     * perangkat lain dihapus dan sesi "ingat saya" situs diakhiri; perangkat ini tetap masuk.
     *
     * @throws ValidationException
     */
    public function update(UpdatePasswordRequest $request): JsonResponse
    {
        $member = $request->member();

        if ($member->hasPassword()) {
            // Lewat provider member, yang juga menerima password MD5 dari sistem lama.
            $provider = Auth::createUserProvider('members');

            if ($provider === null || ! $provider->validateCredentials($member, ['password' => $request->currentPassword()])) {
                throw ValidationException::withMessages(['current_password' => __('site.profile.current_password_wrong')]);
            }
        }

        $member->forceFill([
            'password' => $request->password(),
            'legacy_password' => null,
            'remember_token' => Str::random(60),
        ])->save();

        $this->tokens->revokeOthers($member);

        return ApiResponse::ok(MemberResource::member($member));
    }
}
