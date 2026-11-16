<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Member\Member;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

final class ResetPasswordController extends Controller
{
    /** Panjang minimal password member (matriks fitur B-01). */
    public const int MIN_LENGTH = 8;

    public function create(Request $request, string $token): View
    {
        return view('member.auth.reset-password', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(self::MIN_LENGTH)],
        ]);

        $status = Password::broker('members')->reset(
            [
                'email' => Str::lower(trim($validated['email'])),
                'password' => $validated['password'],
                'token' => $validated['token'],
            ],
            static function (Member $member, string $password): void {
                $member->forceFill([
                    'password' => $password,
                    // MD5 dari sistem lama tidak berlaku lagi setelah password diatur.
                    'legacy_password' => null,
                    // Token "ingat saya" diganti, sehingga perangkat lain yang masih masuk ikut keluar.
                    'remember_token' => Str::random(60),
                    // Tautan yang dipakai dikirim ke email ini, jadi emailnya terbukti milik member.
                    'email_verified_at' => $member->email_verified_at ?? now(),
                ])->save();

                event(new PasswordReset($member));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => __('site.password_reset.invalid'),
            ]);
        }

        return redirect()->route('login')->with('status', __('site.password_reset.done'));
    }
}
