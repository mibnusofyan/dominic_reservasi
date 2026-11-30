<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Http\Api\Mobile\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Status API dan waktu server dalam zona waktu hotel. Aplikasi memakai waktu server untuk menghitung sisa batas bayar
 * tanpa bergantung pada jam ponsel, dan endpoint ini menjadi uji asap setelah deploy.
 */
final class HealthController
{
    public const string VERSION = 'v1';

    public function __invoke(): JsonResponse
    {
        return ApiResponse::ok([
            'status' => 'ok',
            'version' => self::VERSION,
            'server_time' => now()->toIso8601String(),
        ]);
    }
}
