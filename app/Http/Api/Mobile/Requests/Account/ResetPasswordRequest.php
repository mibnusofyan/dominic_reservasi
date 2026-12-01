<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

/**
 * POST /auth/reset-password: kode dari email lupa password dan password baru.
 */
final class ResetPasswordRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->clean(['email', 'code']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => self::emailRules(),
            'code' => self::codeRules(),
            'password' => self::newPasswordRules(),
        ];
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}
