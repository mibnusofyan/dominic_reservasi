<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\AuthCodeFailure;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCodes;
use App\Http\Api\Mobile\Requests\Account\CodeRequest;
use App\Http\Api\Mobile\Resources\MemberResource;
use App\Http\Api\Mobile\Support\AccountErrors;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\ErrorCode;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi email dengan kode untuk member yang masuk sebelum memverifikasi emailnya, misalnya yang mendaftar di situs
 * (docs/mobile/KONTRAK-API.md §4.4.8). Pengganti tautan verifikasi situs; booking membutuhkan email terverifikasi.
 */
final class EmailVerificationController
{
    public function __construct(private readonly MemberAuthCodes $codes) {}

    /**
     * @throws ValidationException
     */
    public function send(Request $request): JsonResponse
    {
        /** @var Member $member */
        $member = $request->user('mobile');

        if ($member->hasVerifiedEmail()) {
            throw new ApiError(ErrorCode::EmailAlreadyVerified);
        }

        if ($member->email === null || $member->email === '') {
            throw ValidationException::withMessages(['email' => __('mobile.account.no_email')]);
        }

        AccountErrors::ensureCanSend($this->codes, AuthCodePurpose::VerifyEmail, $member->email);

        return ApiResponse::ok(MemberResource::pendingCode($this->codes->send(AuthCodePurpose::VerifyEmail, $member)), status: 202);
    }

    public function verify(CodeRequest $request): JsonResponse
    {
        $member = $request->member();
        $code = $this->codes->consume(AuthCodePurpose::VerifyEmail, (string) $member->email, $request->code());

        if ($code instanceof AuthCodeFailure) {
            throw AccountErrors::code($code);
        }

        if ($code->member_id !== $member->id) {
            throw AccountErrors::code(AuthCodeFailure::Expired);
        }

        if (! $member->hasVerifiedEmail()) {
            $member->markEmailAsVerified();
            event(new Verified($member));
        }

        return ApiResponse::ok(MemberResource::member($member));
    }
}
