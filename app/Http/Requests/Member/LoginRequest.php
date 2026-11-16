<?php

declare(strict_types=1);

namespace App\Http\Requests\Member;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LoginRequest extends FormRequest
{
    private const int MAX_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Mencoba masuk sebagai member. Pesan gagalnya sama untuk email yang tidak dikenal, password yang salah,
     * dan akun yang hanya bisa masuk lewat Google, supaya tidak membocorkan email mana yang terdaftar.
     * Password MD5 dari sistem lama diterima dan langsung diganti (MemberUserProvider).
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'email' => Str::lower($this->string('email')->trim()->toString()),
            'password' => $this->string('password')->toString(),
        ];

        if (! Auth::guard('member')->attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('site.auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $minutes = (int) ceil(RateLimiter::availableIn($this->throttleKey()) / 60);

        throw ValidationException::withMessages([
            'email' => trans_choice('site.auth.throttle', $minutes, ['minutes' => $minutes]),
        ]);
    }

    private function throttleKey(): string
    {
        return 'member-login|'.Str::lower($this->string('email')->trim()->toString()).'|'.$this->ip();
    }
}
