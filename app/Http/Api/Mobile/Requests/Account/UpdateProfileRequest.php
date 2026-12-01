<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

use App\Domain\Member\Member;
use Illuminate\Validation\Rule;

/**
 * PATCH /me, dengan aturan form profil situs (App\Http\Requests\Member\UpdateProfileRequest). Hanya isian yang dikirim
 * yang diubah: nama belakang dan telepon boleh dikosongkan, nama depan dan negara tidak. Email tidak bisa diubah dari
 * aplikasi, karena alamat baru harus dikonfirmasi lewat tautan di situs.
 */
final class UpdateProfileRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        $this->clean(['first_name', 'last_name', 'phone']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:50'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:'.Member::PHONE_PATTERN],
            'country_id' => ['sometimes', 'required', 'integer', Rule::exists('countries', 'id')],
            'accepts_marketing' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * Isian yang dikirim, siap disimpan ke member.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        /** @var array<string, mixed> $changes */
        $changes = $this->validated();

        if (array_key_exists('country_id', $changes)) {
            $changes['country_id'] = (int) $changes['country_id'];
        }

        if (array_key_exists('accepts_marketing', $changes)) {
            $changes['accepts_marketing'] = (bool) $changes['accepts_marketing'];
        }

        return $changes;
    }
}
