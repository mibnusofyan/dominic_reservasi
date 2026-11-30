<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Halaman sebuah daftar berhalaman (GET /hotels/{id}/reviews): ?page, mulai 1, dan ?per_page, 1 sampai 50.
 */
final class PageRequest extends MobileRequest
{
    public const int PER_PAGE = 20;

    public const int MAX_PER_PAGE = 50;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'between:1,'.self::MAX_PER_PAGE],
        ];
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::PER_PAGE);
    }
}
