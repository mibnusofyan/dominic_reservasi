<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\GoogleIdToken;
use App\Domain\Member\GoogleIdTokenFailure;
use App\Domain\Member\GoogleSignIn;
use App\Domain\Member\GoogleSignInFailure;
use App\Domain\Member\Member;
use App\Http\Api\Mobile\Requests\Account\GoogleLoginRequest;
use App\Http\Api\Mobile\Requests\Account\LoginRequest;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\DeviceTokens;
use App\Http\Api\Mobile\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Login email dan Google, serta logout (docs/mobile/KONTRAK-API.md §4.4.1, §4.4.2, dan §4.4.9). Akun dicari lewat provider
 * dan GoogleSignIn yang sama dengan situs, jadi akun yang sama bisa dipakai di situs dan aplikasi.
 */
final class AuthController
{
    public function __construct(private readonly DeviceTokens $tokens) {}

    /**
     * Email tidak terdaftar, password salah, akun tanpa password, dan akun yang dihapus dijawab sama persis, supaya email
     * member tidak bisa ditebak. Password MD5 dari sistem lama diterima lalu di-hash ulang (MemberUserProvider).
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = ['email' => $request->email(), 'password' => (string) $request->validated('password')];
        $provider = Auth::createUserProvider('members');
        $member = $provider?->retrieveByCredentials(['email' => $credentials['email']]);

        if ($provider === null || ! $member instanceof Member) {
            // Lama proses untuk email yang tidak terdaftar disamakan dengan pemeriksaan password.
            Hash::make($credentials['password']);

            throw new ApiError(ErrorCode::InvalidCredentials, __('site.auth.failed'));
        }

        if (! $provider->validateCredentials($member, $credentials)) {
            throw new ApiError(ErrorCode::InvalidCredentials, __('site.auth.failed'));
        }

        $provider->rehashPasswordIfRequired($member, $credentials);

        return $this->tokens->signIn($member, $request->deviceId());
    }

    /**
     * ID token Google diperiksa GoogleIdToken, lalu member ditentukan GoogleSignIn seperti login Google situs. 201 bila
     * member baru dibuat.
     */
    public function google(GoogleLoginRequest $request, GoogleIdToken $idTokens, GoogleSignIn $signIn): JsonResponse
    {
        $google = $idTokens->verify($request->idToken());

        if ($google instanceof GoogleIdTokenFailure) {
            throw match ($google) {
                GoogleIdTokenFailure::Invalid => new ApiError(ErrorCode::GoogleTokenInvalid, __('site.google.failed')),
                GoogleIdTokenFailure::Unreachable => new ApiError(ErrorCode::ProviderUnavailable),
                GoogleIdTokenFailure::NotConfigured => new ApiError(ErrorCode::ServiceUnavailable, __('mobile.account.google_unavailable')),
            };
        }

        $member = $signIn->resolve($google);

        if ($member instanceof GoogleSignInFailure) {
            throw match ($member) {
                GoogleSignInFailure::Unverified => new ApiError(ErrorCode::GoogleEmailUnverified, __('site.google.unverified')),
                GoogleSignInFailure::Unavailable => new ApiError(ErrorCode::AccountUnavailable, __('site.google.unavailable')),
                GoogleSignInFailure::Failed, GoogleSignInFailure::Cancelled => new ApiError(ErrorCode::GoogleTokenInvalid, __('site.google.failed')),
            };
        }

        $created = $member->wasRecentlyCreated;

        return $this->tokens->signIn($member->refresh(), $request->deviceId(), $created ? 201 : 200, ['new_member' => $created]);
    }

    /**
     * Menghapus token perangkat ini saja; perangkat lain tetap masuk.
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var Member $member */
        $member = $request->user('mobile');
        $member->currentAccessToken()->delete();

        return ApiResponse::ok(null);
    }
}
