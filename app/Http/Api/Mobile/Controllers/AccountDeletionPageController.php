<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\AuthCodeFailure;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCodes;
use App\Domain\Member\MemberDeletion;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * Halaman web hapus akun tanpa aplikasi (keputusan M-11; docs/mobile/KONTRAK-API.md §7.5). Alamatnya didaftarkan di Play
 * Console, seperti yang diwajibkan kebijakan Google Play untuk aplikasi yang bisa membuat akun.
 *
 * Tiga langkah tanpa sesi, seperti halaman mobile lain: email, lalu kode 6 digit dari email beserta persetujuan, lalu akun
 * dihapus MemberDeletion, sama dengan DELETE /me. Kode email menggantikan token CSRF: permintaan dari situs lain tidak bisa
 * menghapus akun tanpa kode itu. Langkah email dijawab sama untuk semua email, termasuk jeda kirim ulangnya, dan booking
 * aktif baru diperiksa setelah kode terbukti, supaya halaman ini tidak bisa dipakai menebak email member atau bookingnya.
 *
 * Mengikuti saklar API mobile: bila MOBILE_API_ENABLED mati, halaman ini 404, karena aplikasinya belum dirilis.
 */
final class AccountDeletionPageController
{
    private const string CODE_PATTERN = '/^[0-9]{6}$/';

    public function __construct(
        private readonly MemberAuthCodes $codes,
        private readonly MemberDeletion $deletion,
    ) {}

    public function show(): Response
    {
        self::ensureEnabled();

        return self::page('email');
    }

    /**
     * Mengirim kode ke email itu bila dipakai member, atau membuat baris pengganti bila tidak. Selama jeda kirim ulang, kode
     * sebelumnya masih berlaku, jadi halaman langsung ke langkah kode dengan keterangan jedanya.
     */
    public function sendCode(Request $request): Response
    {
        self::ensureEnabled();

        $email = self::email($request);
        $validator = Validator::make(['email' => $email], ['email' => ['required', 'string', 'email', 'max:150']], [], self::attributes());

        if ($validator->fails()) {
            return self::page('email', ['email' => $email, 'errors' => self::errors($validator->errors())], 422);
        }

        $availableAt = $this->codes->availableAt(AuthCodePurpose::DeleteAccount, $email);

        if ($availableAt !== null) {
            $seconds = max(1, (int) ceil(now()->diffInSeconds($availableAt)));

            return self::page('code', ['email' => $email, 'notice' => trans_choice('mobile.account.code_cooldown', $seconds, ['seconds' => $seconds])]);
        }

        $member = Member::query()->where('email', $email)->first();

        if ($member === null) {
            $this->codes->decoy(AuthCodePurpose::DeleteAccount, $email);
        } else {
            $this->codes->send(AuthCodePurpose::DeleteAccount, $member);
        }

        return self::page('code', ['email' => $email]);
    }

    public function destroy(Request $request): Response
    {
        self::ensureEnabled();

        $email = self::email($request);
        $code = trim($request->string('code')->toString());
        $validator = Validator::make(
            ['email' => $email, 'code' => $code, 'confirm' => $request->input('confirm')],
            [
                'email' => ['required', 'string', 'email', 'max:150'],
                'code' => ['required', 'string', 'regex:'.self::CODE_PATTERN],
                'confirm' => ['accepted'],
            ],
            ['code.regex' => __('mobile.validation.code_format'), 'confirm.accepted' => __('mobile.delete_page.confirm_required')],
            self::attributes(),
        );

        if ($validator->fails()) {
            $step = $validator->errors()->has('email') ? 'email' : 'code';

            return self::page($step, ['email' => $email, 'errors' => self::errors($validator->errors())], 422);
        }

        $consumed = $this->codes->consume(AuthCodePurpose::DeleteAccount, $email, $code);
        $member = $consumed instanceof AuthCodeFailure ? null : $this->codes->owner($consumed);

        if ($member === null) {
            $failure = $consumed instanceof AuthCodeFailure ? $consumed : AuthCodeFailure::Expired;
            $message = $failure === AuthCodeFailure::Invalid ? __('mobile.errors.CODE_INVALID') : __('mobile.errors.CODE_EXPIRED');

            return self::page('code', ['email' => $email, 'errors' => self::errors(new MessageBag(['code' => [$message]]))], 422);
        }

        $blocking = $this->deletion->delete($member);

        if ($blocking !== []) {
            return self::page('blocked', ['bookingCodes' => $blocking], 409);
        }

        return self::page('done');
    }

    private static function ensureEnabled(): void
    {
        abort_unless((bool) config('mobile.enabled'), 404);
    }

    private static function email(Request $request): string
    {
        return strtolower(trim($request->string('email')->toString()));
    }

    /**
     * @return array<string, string>
     */
    private static function attributes(): array
    {
        return [
            'email' => __('mobile.attributes.email'),
            'code' => __('mobile.attributes.code'),
            'confirm' => __('mobile.attributes.confirm'),
        ];
    }

    /**
     * Galat untuk @error di Blade. Halaman ini di luar grup web, jadi tidak ada $errors dari sesi.
     */
    private static function errors(MessageBag $messages): ViewErrorBag
    {
        return (new ViewErrorBag)->put('default', $messages);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function page(string $step, array $data = [], int $status = 200): Response
    {
        return response()
            ->view('mobile.delete-account', [
                'step' => $step,
                'email' => '',
                'notice' => null,
                'bookingCodes' => [],
                'errors' => new ViewErrorBag,
                // Bagian masa simpan data di kebijakan privasi situs, di host yang sama dengan halaman ini.
                'privacyUrl' => route('privacy', absolute: false).'#'.__('mobile.delete_page.privacy_anchor'),
                ...$data,
            ], $status)
            ->header('Cache-Control', 'no-store');
    }
}
