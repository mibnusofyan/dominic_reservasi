<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Galat API mobile yang sudah punya kode kontrak, misalnya API yang dimatikan atau kunci akses yang salah. Dijawab apa
 * adanya dan tidak dicatat di log, karena ini keadaan yang diharapkan, bukan kesalahan aplikasi.
 */
final class ApiError extends RuntimeException implements ShouldntReport
{
    /**
     * @param  array<string, array<int, string>>  $fields
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        ?string $message = null,
        public readonly array $fields = [],
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message ?? $errorCode->message());
    }

    /**
     * Dipanggil penangan exception Laravel sebelum render lainnya.
     */
    public function render(): JsonResponse
    {
        return ApiResponse::error($this->errorCode, $this->getMessage(), $this->fields, $this->details, $this->headers);
    }
}
