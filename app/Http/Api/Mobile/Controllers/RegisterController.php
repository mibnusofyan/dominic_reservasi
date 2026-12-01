<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\AuthCodeFailure;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCodes;
use App\Http\Api\Mobile\Requests\Account\EmailRequest;
use App\Http\Api\Mobile\Requests\Account\RegisterRequest;
use App\Http\Api\Mobile\Requests\Account\VerifyRegistrationRequest;
use App\Http\Api\Mobile\Resources\MemberResource;
use App\Http\Api\Mobile\Support\AccountErrors;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\DeviceTokens;
use App\Http\Api\Mobile\Support\ErrorCode;
use App\Http\Api\Mobile\Support\SiteUrl;
use App\Notifications\MemberAlreadyRegistered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Pendaftaran dengan kode email (keputusan M-05, docs/mobile/KONTRAK-API.md §4.4.3). Semantiknya mengikuti halaman daftar
 * situs (App\Http\Controllers\Member\RegisterController), dengan kode 6 digit sebagai pengganti tautan verifikasi:
 * - email baru: member dibuat dan kode dikirim;
 * - email terdaftar yang sudah terverifikasi: pemiliknya menerima email "sudah terdaftar" situs;
 * - email terdaftar yang belum terverifikasi: kode dikirim, tanpa mengubah data dan password member;
 * - email milik akun yang dihapus: tidak ada yang dikirim.
 * Jawabannya selalu 202 dengan bentuk yang sama, supaya tidak bisa dipakai menebak email member.
 */
final class RegisterController
{
    public function __construct(
        private readonly MemberAuthCodes $codes,
        private readonly DeviceTokens $tokens,
    ) {}

    public function store(RegisterRequest $request): JsonResponse
    {
        /** @var array{first_name: string, last_name?: ?string, phone?: ?string, country_id: int|string, password: string, accepts_marketing?: bool|string|null} $data */
        $data = $request->validated();
        $email = $request->email();

        // Password di-hash di setiap jalur, supaya lama prosesnya tidak membedakan email baru dan email terdaftar.
        $hash = Hash::make($data['password']);

        AccountErrors::ensureCanSend($this->codes, AuthCodePurpose::Register, $email);

        $existing = Member::query()->withTrashed()->where('email', $email)->first();

        if ($existing === null) {
            try {
                $member = Member::query()->create([
                    'first_name' => $data['first_name'],
                    // Isian opsional boleh tidak dikirim sama sekali.
                    'last_name' => $data['last_name'] ?? null,
                    'email' => $email,
                    'phone' => $data['phone'] ?? null,
                    'country_id' => (int) $data['country_id'],
                    'password' => $hash,
                    'accepts_marketing' => (bool) ($data['accepts_marketing'] ?? false),
                    'joined_at' => today(),
                ]);
            } catch (UniqueConstraintViolationException) {
                // Pendaftaran lain untuk email yang sama baru saja membuat member dan mengirim kodenya.
                AccountErrors::ensureCanSend($this->codes, AuthCodePurpose::Register, $email);

                throw new ApiError(ErrorCode::RateLimited, headers: ['Retry-After' => (string) MemberAuthCodes::RESEND_SECONDS]);
            }

            $code = $this->codes->send(AuthCodePurpose::Register, $member, ['password' => $hash]);
        } elseif ($existing->trashed()) {
            $code = $this->codes->decoy(AuthCodePurpose::Register, $email);
        } elseif ($existing->hasVerifiedEmail()) {
            $code = $this->codes->decoy(AuthCodePurpose::Register, $email);
            $this->notifyAlreadyRegistered($existing);
        } else {
            $code = $this->codes->send(AuthCodePurpose::Register, $existing, ['password' => $hash]);
        }

        return ApiResponse::ok(MemberResource::pendingCode($code), status: 202);
    }

    /**
     * Kode yang benar membuktikan email: password pendaftaran yang kodenya dibuktikan menjadi password member, email
     * terverifikasi, sesi lain diakhiri, lalu perangkat ini masuk. Seperti GoogleSignIn, password yang belum terbukti milik
     * pemilik email tidak dipertahankan.
     */
    public function verify(VerifyRegistrationRequest $request): JsonResponse
    {
        $code = $this->codes->consume(AuthCodePurpose::Register, $request->email(), $request->code());

        if ($code instanceof AuthCodeFailure) {
            throw AccountErrors::code($code);
        }

        $member = $this->codes->owner($code);
        $hash = $code->payload['password'] ?? null;

        if ($member === null || ! is_string($hash)) {
            throw AccountErrors::code(AuthCodeFailure::Expired);
        }

        DB::transaction(function () use ($member, $hash): void {
            $newlyVerified = ! $member->hasVerifiedEmail();

            $member->forceFill([
                'password' => $hash,
                'legacy_password' => null,
                // Token "ingat saya" situs diganti, sehingga sesi lain yang masuk dengan password lama ikut keluar.
                'remember_token' => Str::random(60),
                'email_verified_at' => $member->email_verified_at ?? now(),
            ])->save();

            $this->tokens->revokeAll($member);

            if ($newlyVerified) {
                event(new Verified($member));
            }
        });

        return $this->tokens->signIn($member, $request->deviceId(), 201);
    }

    /**
     * Kode baru untuk pendaftaran terakhir email ini dalam 24 jam, dengan password pendaftaran tersebut. Keadaan emailnya
     * diperiksa ulang seperti saat mendaftar.
     */
    public function resend(EmailRequest $request): JsonResponse
    {
        $email = $request->email();
        $last = $this->codes->latestRegistration($email)
            ?? throw new ApiError(ErrorCode::CodeExpired, __('mobile.account.register_again'));

        AccountErrors::ensureCanSend($this->codes, AuthCodePurpose::Register, $email);

        $member = Member::query()->withTrashed()->where('email', $email)->first();
        $hash = $last->payload['password'] ?? null;

        if ($member === null || $member->trashed() || (! $member->hasVerifiedEmail() && ! is_string($hash))) {
            $code = $this->codes->decoy(AuthCodePurpose::Register, $email);
        } elseif ($member->hasVerifiedEmail()) {
            $code = $this->codes->decoy(AuthCodePurpose::Register, $email);
            $this->notifyAlreadyRegistered($member);
        } else {
            $code = $this->codes->send(AuthCodePurpose::Register, $member, ['password' => $hash]);
        }

        return ApiResponse::ok(MemberResource::pendingCode($code), status: 202);
    }

    /**
     * Email situs untuk pemilik email yang sudah terdaftar, berisi tautan masuk dan lupa password di situs grup.
     */
    private function notifyAlreadyRegistered(Member $member): void
    {
        $member->notify((new MemberAlreadyRegistered(
            SiteUrl::absolute(route('login', absolute: false)),
            SiteUrl::absolute(route('password.request', absolute: false)),
        ))->locale(app()->getLocale()));
    }
}
