<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use Illuminate\Http\JsonResponse;

/**
 * Bentuk jawaban API mobile (docs/mobile/KONTRAK-API.md §1.1):
 * - berhasil: {"data": …, "meta": {…}}; meta selalu objek, juga bila kosong;
 * - galat: {"error": {"code": "…", "message": "…", "fields": {…}}}; fields hanya untuk galat validasi.
 */
final class ApiResponse
{
    /**
     * Garis miring dan huruf non-ASCII ditulis apa adanya. PRESERVE_ZERO_FRACTION menjaga angka pecahan seperti rata-rata
     * rating 5.0 tetap pecahan, bukan 5, karena aplikasi membedakan tipenya.
     */
    public const int JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     */
    public static function ok(mixed $data, array $meta = [], int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse(['data' => $data, 'meta' => (object) $meta], $status, $headers, self::JSON_FLAGS);
    }

    /**
     * @param  array<string, array<int, string>>  $fields  pesan validasi per isian
     * @param  array<string, mixed>  $details  data tambahan di objek error, misalnya alasan kamar tidak tersedia
     * @param  array<string, string|list<string>>  $headers
     * @param  int|null  $status  status HTTP bila berbeda dari bawaan kodenya
     */
    public static function error(
        ErrorCode $code,
        ?string $message = null,
        array $fields = [],
        array $details = [],
        array $headers = [],
        ?int $status = null,
    ): JsonResponse {
        $error = ['code' => $code->value, 'message' => $message ?? $code->message()];
        if ($fields !== []) {
            $error['fields'] = (object) $fields;
        }

        return new JsonResponse(['error' => $error + $details], $status ?? $code->status(), $headers, self::JSON_FLAGS);
    }
}
