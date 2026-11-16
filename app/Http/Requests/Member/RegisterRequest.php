<?php

declare(strict_types=1);

namespace App\Http\Requests\Member;

use App\Domain\Member\Member;
use App\Support\Turnstile;
use App\Support\TurnstileResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Formulir pendaftaran member dengan email (matriks fitur B-01): tanpa nomor KTP, password minimal 8 karakter,
 * dan dilindungi Cloudflare Turnstile. Nomor telepon boleh kosong; diminta sebelum checkout (B-08).
 */
final class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn (string $key): ?string => trim($this->string($key)->toString()) === '' ? null : trim($this->string($key)->toString());

        $this->merge([
            'first_name' => $clean('first_name'),
            'last_name' => $clean('last_name'),
            'email' => ($email = $clean('email')) === null ? null : strtolower($email),
            'phone' => $clean('phone'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:50'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?\(?[0-9][0-9 ().-]{6,}$/'],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
            'password' => ['required', 'confirmed', Password::min(Member::MIN_PASSWORD_LENGTH)],
            'privacy' => ['accepted'],
            'accepts_marketing' => ['nullable', 'boolean'],
            Turnstile::FIELD => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'privacy.accepted' => __('site.register.privacy_required'),
            Turnstile::FIELD.'.required' => __('site.turnstile.failed'),
        ];
    }

    /**
     * Turnstile baru diperiksa bila isian lain sudah benar, supaya Cloudflare tidak dipanggil untuk formulir
     * yang memang salah isi. Tokennya hanya berlaku sekali; widget membuat token baru setelah halaman dimuat ulang.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $result = Turnstile::verify($this->string(Turnstile::FIELD)->toString());

                if ($result !== TurnstileResult::Passed) {
                    $validator->errors()->add(Turnstile::FIELD, $result === TurnstileResult::Unavailable
                        ? __('site.turnstile.unavailable')
                        : __('site.turnstile.failed'));
                }
            },
        ];
    }
}
