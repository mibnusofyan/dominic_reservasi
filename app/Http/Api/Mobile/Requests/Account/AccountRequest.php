<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

use App\Domain\Member\Member;
use App\Http\Api\Mobile\Requests\MobileRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Dasar formulir akun (docs/mobile/KONTRAK-API.md §4.3). Aturan isiannya sama dengan form situs: spasi di awal dan akhir
 * dibuang, isian kosong dibaca sebagai tidak diisi, dan email disimpan dalam huruf kecil.
 */
abstract class AccountRequest extends MobileRequest
{
    /** device_id dibuat aplikasi sekali per pemasangan (UUID v4), §4.1. */
    private const string DEVICE_ID_PATTERN = '/^[A-Za-z0-9._:-]{8,64}$/';

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('mobile.validation.code_format'),
        ];
    }

    public function email(): string
    {
        return (string) $this->validated('email');
    }

    /**
     * Member yang masuk dengan token, untuk endpoint di belakang auth:mobile.
     */
    public function member(): Member
    {
        /** @var Member $member */
        $member = $this->user('mobile');

        return $member;
    }

    public function deviceId(): string
    {
        return (string) $this->validated('device_id');
    }

    /**
     * Membersihkan isian teks yang dikirim: spasi di awal dan akhir dibuang dan isian kosong menjadi null. Email juga
     * dijadikan huruf kecil. Password tidak pernah ikut dibersihkan.
     *
     * @param  list<string>  $keys
     */
    protected function clean(array $keys): void
    {
        $values = [];

        foreach ($keys as $key) {
            $value = $this->input($key);

            if (! is_string($value)) {
                continue;
            }

            $value = trim($value);
            $values[$key] = $value === '' ? null : ($key === 'email' ? strtolower($value) : $value);
        }

        $this->merge($values);
    }

    /**
     * @return list<string>
     */
    protected static function emailRules(): array
    {
        return ['required', 'string', 'email', 'max:150'];
    }

    /**
     * @return list<string>
     */
    protected static function deviceRules(): array
    {
        return ['required', 'string', 'regex:'.self::DEVICE_ID_PATTERN];
    }

    /**
     * @return list<string>
     */
    protected static function codeRules(): array
    {
        return ['required', 'string', 'regex:/^[0-9]{6}$/'];
    }

    /**
     * Password baru, seperti form situs: minimal Member::MIN_PASSWORD_LENGTH dan sama dengan password_confirmation.
     *
     * @return list<mixed>
     */
    protected static function newPasswordRules(): array
    {
        return ['required', 'string', 'confirmed', Password::min(Member::MIN_PASSWORD_LENGTH)];
    }
}
