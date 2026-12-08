<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\AuthCodeFailure;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCodes;
use App\Domain\Member\MemberDeletion;
use App\Http\Api\Mobile\Requests\Account\DeleteAccountRequest;
use App\Http\Api\Mobile\Resources\MemberResource;
use App\Http\Api\Mobile\Support\AccountErrors;
use App\Http\Api\Mobile\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Hapus akun dari aplikasi (keputusan M-11; docs/mobile/KONTRAK-API.md §7). Member membuktikan dirinya dengan password, atau
 * dengan kode email bila akunnya tanpa password (hanya Google). Penghapusannya dikerjakan MemberDeletion, yang juga dipakai
 * halaman web hapus akun. Booking aktif diperiksa lebih dulu, supaya password atau kode tidak terpakai sia-sia.
 */
final class AccountDeletionController
{
    public function __construct(
        private readonly MemberAuthCodes $codes,
        private readonly MemberDeletion $deletion,
    ) {}

    /**
     * POST /me/deletion-code: kode untuk menghapus akun, dikirim ke email member.
     *
     * @throws ValidationException
     */
    public function sendCode(Request $request): JsonResponse
    {
        /** @var Member $member */
        $member = $request->user('mobile');

        $this->ensureNoActiveBookings($member);

        if ($member->email === null || $member->email === '') {
            throw ValidationException::withMessages(['email' => __('mobile.account.no_email')]);
        }

        AccountErrors::ensureCanSend($this->codes, AuthCodePurpose::DeleteAccount, $member->email);

        return ApiResponse::ok(MemberResource::pendingCode($this->codes->send(AuthCodePurpose::DeleteAccount, $member)), status: 202);
    }

    /**
     * DELETE /me. Aplikasi mengirimnya sebagai POST dengan X-HTTP-Method-Override (§1.1). Semua token member ikut terhapus,
     * jadi permintaan berikutnya dengan token ini dijawab 401.
     *
     * @throws ValidationException
     */
    public function destroy(DeleteAccountRequest $request): JsonResponse
    {
        $member = $request->member();

        $this->ensureNoActiveBookings($member);

        if ($request->usesCode()) {
            $code = $this->codes->consume(AuthCodePurpose::DeleteAccount, (string) $member->email, $request->code());

            if ($code instanceof AuthCodeFailure) {
                throw AccountErrors::code($code);
            }

            if ($code->member_id !== $member->id) {
                throw AccountErrors::code(AuthCodeFailure::Expired);
            }
        } else {
            // Lewat provider member, yang juga menerima password MD5 dari sistem lama.
            $provider = Auth::createUserProvider('members');

            if ($provider === null || ! $provider->validateCredentials($member, ['password' => $request->password()])) {
                throw ValidationException::withMessages(['password' => __('mobile.account.password_wrong')]);
            }
        }

        $blocking = $this->deletion->delete($member);

        if ($blocking !== []) {
            throw AccountErrors::activeBookings($blocking);
        }

        return ApiResponse::ok(null);
    }

    private function ensureNoActiveBookings(Member $member): void
    {
        $blocking = $this->deletion->activeBookings($member);

        if ($blocking !== []) {
            throw AccountErrors::activeBookings($blocking);
        }
    }
}
