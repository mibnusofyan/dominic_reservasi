<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

/**
 * PUT /me/password, seperti ganti password di profil situs: password saat ini wajib bila member sudah punya password;
 * member yang selama ini hanya masuk lewat Google membuat password pertamanya tanpa itu.
 */
final class UpdatePasswordRequest extends AccountRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'current_password' => $this->member()->hasPassword() ? ['required', 'string'] : ['nullable'],
            'password' => self::newPasswordRules(),
        ];
    }

    public function currentPassword(): string
    {
        return (string) $this->validated('current_password');
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}
