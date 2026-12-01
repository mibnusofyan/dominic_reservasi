<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\Country;
use App\Http\Api\Mobile\Resources\MemberResource;
use App\Http\Api\Mobile\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Daftar negara untuk form daftar dan profil, urut nama seperti di situs. Pilihan awalnya Indonesia, sama dengan form
 * daftar situs (docs/mobile/KONTRAK-API.md §4.3).
 */
final class CountryController
{
    public function __invoke(): JsonResponse
    {
        $countries = Country::query()->orderBy('name')->get(['id', 'iso2', 'name', 'phone_code']);
        $default = Country::query()->where('iso2', 'ID')->value('id');

        return ApiResponse::ok(
            $countries->map(MemberResource::country(...))->values()->all(),
            ['default_country_id' => $default === null ? null : (int) $default],
        );
    }
}
