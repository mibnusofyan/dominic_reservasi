<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

/**
 * POST /auth/register/verify: kode pendaftaran dari email, lalu perangkat ini masuk.
 */
final class VerifyRegistrationRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->clean(['email', 'code', 'device_id']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => self::emailRules(),
            'code' => self::codeRules(),
            'device_id' => self::deviceRules(),
        ];
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }
}
