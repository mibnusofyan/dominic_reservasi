<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

/**
 * Permintaan yang hanya membawa email: kirim ulang kode pendaftaran dan lupa password.
 */
final class EmailRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->clean(['email']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['email' => self::emailRules()];
    }
}
