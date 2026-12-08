<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Account;

/**
 * DELETE /me (docs/mobile/KONTRAK-API.md §7.2): akun dengan password dikonfirmasi dengan password; akun tanpa password (hanya
 * Google) dengan kode dari POST /me/deletion-code. Kode juga diterima untuk akun berpassword, karena pemilik email selalu bisa
 * mengatur password baru lewat lupa password; bila kode dikirim, password tidak diperiksa.
 */
final class DeleteAccountRequest extends AccountRequest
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
        return $this->usesCode()
            ? ['code' => self::codeRules()]
            : ['password' => ['required', 'string']];
    }

    public function usesCode(): bool
    {
        return $this->filled('code') || ! $this->member()->hasPassword();
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}
