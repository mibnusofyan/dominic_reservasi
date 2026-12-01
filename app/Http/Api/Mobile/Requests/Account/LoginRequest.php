<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

/**
 * POST /auth/login. Panjang password tidak diperiksa, karena password lama bisa lebih pendek dari aturan sekarang.
 */
final class LoginRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->clean(['email', 'device_id']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_id' => self::deviceRules(),
        ];
    }
}
