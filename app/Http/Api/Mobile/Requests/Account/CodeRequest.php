<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

/**
 * POST /me/email/verify: kode verifikasi email untuk member yang sedang masuk.
 */
final class CodeRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->clean(['code']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['code' => self::codeRules()];
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }
}
