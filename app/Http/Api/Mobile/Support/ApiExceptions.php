<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Galat di bawah /api/mobile sebagai JSON berformat kontrak (bootstrap/app.php), termasuk alamat yang tidak ada dan
 * metode HTTP yang salah, sehingga API tidak memerlukan route fallback. Rincian internal tidak pernah dikirim ke aplikasi;
 * exception tetap dicatat di log seperti biasa.
 */
final class ApiExceptions
{
    public static function handles(Request $request): bool
    {
        return $request->is('api/mobile', 'api/mobile/*');
    }

    /**
     * Jawaban untuk sebuah exception, atau null bila jawabannya sudah ditentukan pemanggil (HttpResponseException).
     * Exception Laravel sudah diubah lebih dulu oleh penangannya: model yang tidak ditemukan menjadi 404, dan otorisasi
     * yang ditolak menjadi 403.
     */
    public static function render(Throwable $exception): ?JsonResponse
    {
        return match (true) {
            $exception instanceof HttpResponseException => null,
            $exception instanceof ValidationException => ApiResponse::error(ErrorCode::ValidationFailed, fields: $exception->errors()),
            // Token tidak ada atau tidak sah. Ditolak sebelum middleware akun yang memasang no-store berjalan, jadi
            // header itu dipasang di sini (KONTRAK-API.md §4.1).
            $exception instanceof AuthenticationException => ApiResponse::error(
                ErrorCode::Unauthenticated,
                headers: ['Cache-Control' => 'no-store, private'],
            ),
            $exception instanceof HttpExceptionInterface => self::http($exception),
            default => ApiResponse::error(ErrorCode::ServerError),
        };
    }

    /**
     * Galat HTTP beserta header-nya, misalnya Allow pada 405 dan Retry-After pada 429.
     */
    private static function http(HttpExceptionInterface $exception): JsonResponse
    {
        $status = $exception->getStatusCode();
        $code = match ($status) {
            401 => ErrorCode::Unauthenticated,
            403 => ErrorCode::Forbidden,
            404 => ErrorCode::NotFound,
            405 => ErrorCode::MethodNotAllowed,
            429 => ErrorCode::RateLimited,
            503 => ErrorCode::ServiceUnavailable,
            default => $status < 500 ? ErrorCode::BadRequest : ErrorCode::ServerError,
        };

        /** @var array<string, string|list<string>> $headers */
        $headers = $exception->getHeaders();

        return ApiResponse::error($code, headers: $headers, status: $code === ErrorCode::BadRequest ? $status : null);
    }
}
