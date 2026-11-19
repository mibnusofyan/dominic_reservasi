<?php

declare(strict_types=1);

namespace App\Http\Requests\Member;

use App\Domain\Member\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Data diri di profil member (matriks fitur B-07): tanpa nomor KTP. Email diganti lewat formulir tersendiri,
 * karena perlu verifikasi alamat baru.
 */
final class UpdateProfileRequest extends FormRequest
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
            'phone' => ['nullable', 'string', 'max:20', 'regex:'.Member::PHONE_PATTERN],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
            'accepts_marketing' => ['nullable', 'boolean'],
        ];
    }
}
