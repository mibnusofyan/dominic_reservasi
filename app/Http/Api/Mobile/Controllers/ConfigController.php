<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\Member;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\SiteUrl;
use Illuminate\Http\JsonResponse;

/**
 * Aturan situs yang juga diperiksa aplikasi sebelum mengirim formulir: batas booking (config/booking.php), panjang
 * minimal password, bahasa yang didukung (dipilih lewat Accept-Language), dan alamat kebijakan privasi. Aplikasi membaca angka ini dari server, bukan menyalinnya,
 * supaya batasnya selalu sama dengan situs.
 */
final class ConfigController
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::ok([
            'booking' => [
                'max_nights' => (int) config('booking.max_nights'),
                'max_rooms' => (int) config('booking.max_rooms'),
                'max_guests' => (int) config('booking.max_guests'),
                'max_extrabeds' => (int) config('booking.max_extrabeds'),
                'max_special_request' => (int) config('booking.max_special_request'),
                'max_review_comment' => (int) config('booking.max_review_comment'),
            ],
            'account' => [
                'min_password_length' => Member::MIN_PASSWORD_LENGTH,
            ],
            'locales' => array_keys((array) config('site.locales')),
            'privacy_policy_url' => SiteUrl::absolute(route('privacy', absolute: false)),
        ]);
    }
}
