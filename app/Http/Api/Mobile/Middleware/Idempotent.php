<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Middleware;

use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ErrorCode;
use App\Http\Api\Mobile\Support\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Header Idempotency-Key untuk endpoint ber-token yang membuat data (docs/mobile/KONTRAK-API.md §5.3):
 * - kunci baru: permintaan diproses; jawaban yang berhasil disimpan, jawaban galat tidak, jadi boleh dicoba lagi;
 * - kunci dan isi sama, permintaan pertama sudah selesai: jawaban pertama dikirim ulang apa adanya dengan header
 *   Idempotent-Replayed: true;
 * - kunci sama, isi berbeda: 422 IDEMPOTENCY_KEY_REUSED;
 * - kunci sama, permintaan pertama masih berjalan: 409 REQUEST_IN_PROGRESS.
 *
 * Kunci berlaku per member. Dipasang sesudah auth:mobile.
 */
final class Idempotent
{
    public const string HEADER = 'Idempotency-Key';

    public const string REPLAYED_HEADER = 'Idempotent-Replayed';

    /**
     * Permintaan pertama yang belum selesai selama ini dianggap terhenti, misalnya karena proses PHP mati, supaya kunci
     * itu tidak tertahan sampai dihapus.
     */
    private const int ABANDONED_AFTER_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);

        if (! is_string($key) || ! Str::isUuid($key)) {
            throw ValidationException::withMessages(['idempotency_key' => [__('mobile.validation.idempotency_key')]]);
        }

        $memberId = (int) $request->user('mobile')?->getAuthIdentifier();
        $endpoint = $request->method().' '.$request->route()?->getName();
        $hash = hash('sha256', $endpoint.'|'.json_encode(self::canonical($request->all()), JSON_UNESCAPED_UNICODE));

        $record = $this->claim($memberId, $key, $endpoint, $hash);

        if ($record instanceof Response) {
            return $record;
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $record->delete();

            throw $exception;
        }

        if ($response->isSuccessful()) {
            $record->forceFill([
                'state' => IdempotencyKey::COMPLETED,
                'response_code' => $response->getStatusCode(),
                'response_body' => (string) $response->getContent(),
            ])->save();
        } else {
            $record->delete();
        }

        return $response;
    }

    /**
     * Baris kunci baru untuk permintaan ini, atau jawaban untuk kunci yang sudah pernah dipakai.
     */
    private function claim(int $memberId, string $key, string $endpoint, string $hash): IdempotencyKey|Response
    {
        $existing = $this->find($memberId, $key);

        if ($existing !== null && $existing->state === IdempotencyKey::PROCESSING
            && $existing->updated_at?->lte(now()->subSeconds(self::ABANDONED_AFTER_SECONDS))) {
            $existing->delete();
            $existing = null;
        }

        if ($existing === null) {
            try {
                return IdempotencyKey::query()->create([
                    'member_id' => $memberId,
                    'key' => $key,
                    'endpoint' => $endpoint,
                    'request_hash' => $hash,
                    'state' => IdempotencyKey::PROCESSING,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Permintaan lain dengan kunci yang sama baru saja mulai.
                $existing = $this->find($memberId, $key) ?? throw new ApiError(ErrorCode::RequestInProgress);
            }
        }

        if (! hash_equals($existing->request_hash, $hash)) {
            throw new ApiError(ErrorCode::IdempotencyKeyReused);
        }

        if ($existing->state !== IdempotencyKey::COMPLETED) {
            throw new ApiError(ErrorCode::RequestInProgress);
        }

        return new Response((string) $existing->response_body, (int) $existing->response_code, [
            'Content-Type' => 'application/json',
            self::REPLAYED_HEADER => 'true',
        ]);
    }

    private function find(int $memberId, string $key): ?IdempotencyKey
    {
        return IdempotencyKey::query()->where('member_id', $memberId)->where('key', $key)->first();
    }

    /**
     * Isi permintaan dengan kunci objek diurutkan, supaya urutan isian tidak membedakan dua kiriman yang sama.
     */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }
}
