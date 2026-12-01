<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

use App\Domain\Member\Member;
use Illuminate\Validation\Rule;

/**
 * POST /auth/register, dengan aturan form daftar situs (App\Http\Requests\Member\RegisterRequest) tanpa Cloudflare
 * Turnstile, yang hanya ada di halaman web. Telepon boleh kosong; booking memintanya nanti.
 */
final class RegisterRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->clean(['first_name', 'last_name', 'email', 'phone']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:50'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => self::emailRules(),
            'phone' => ['nullable', 'string', 'max:20', 'regex:'.Member::PHONE_PATTERN],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
            'password' => self::newPasswordRules(),
            'privacy' => ['accepted'],
            'accepts_marketing' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['privacy.accepted' => __('site.register.privacy_required')] + parent::messages();
    }
}
