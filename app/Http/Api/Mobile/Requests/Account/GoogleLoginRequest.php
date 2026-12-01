<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

/**
 * POST /auth/google: ID token dari Google Sign-In di aplikasi.
 */
final class GoogleLoginRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->clean(['id_token', 'device_id']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'id_token' => ['required', 'string', 'max:4096'],
            'device_id' => self::deviceRules(),
        ];
    }

    public function idToken(): string
    {
        return (string) $this->validated('id_token');
    }
}
