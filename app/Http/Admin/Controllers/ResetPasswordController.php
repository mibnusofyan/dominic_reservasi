<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Staff\Staff;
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
    public function create(Request $request, string $token): View
    {
        return view('admin.auth.reset-password', [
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
            'password' => ['required', 'confirmed', PasswordRule::min(10)],
        ]);

        $status = Password::broker('staff')->reset(
            [
                'email' => Str::lower(trim($validated['email'])),
                'password' => $validated['password'],
                'token' => $validated['token'],
                'is_active' => true,
            ],
            static function (Staff $staff, string $password): void {
                // Token "ingat saya" diganti, sehingga perangkat lain yang masih login ikut keluar.
                $staff->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($staff));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Tautan ini tidak berlaku atau sudah kedaluwarsa. Minta tautan baru.',
            ]);
        }

        return redirect()->route('admin.login')->with('status', 'Password sudah diatur. Silakan masuk.');
    }
}
