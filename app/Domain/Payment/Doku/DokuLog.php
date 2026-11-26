<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentLog;
use App\Domain\Payment\PaymentLogType;

/**
 * Catatan komunikasi dengan Doku di payment_logs. Hanya bagian yang perlu untuk menelusuri tagihan yang disimpan:
 * nomor tagihan, nominal, status, kanal, dan pesan galat. Data tamu, kredensial, tanda tangan, dan alamat halaman bayar
 * (yang bisa membuka data tamu di halaman Doku) tidak pernah ikut.
 */
final class DokuLog
{
    /**
     * Bentuk isi yang disimpan: true berarti nilainya disimpan apa adanya (teks, angka, atau daftar teks), larik berarti
     * hanya kunci di dalamnya yang disimpan.
     *
     * @var array<string, mixed>
     */
    private const array KEPT = [
        'message' => true,
        'error_messages' => true,
        'error' => ['code' => true, 'message' => true, 'type' => true],
        'order' => ['invoice_number' => true, 'amount' => true, 'currency' => true, 'language' => true, 'auto_redirect' => true],
        'payment' => ['payment_due_date' => true, 'expired_date' => true],
        'transaction' => ['status' => true, 'date' => true, 'original_request_id' => true],
        'channel' => ['id' => true],
        'service' => ['id' => true],
        'acquirer' => ['id' => true],
        'response' => [
            'order' => ['invoice_number' => true, 'amount' => true, 'currency' => true],
            'payment' => ['payment_due_date' => true, 'expired_date' => true],
        ],
    ];

    private const int MAX_TEXT = 500;

    /**
     * @param  array<mixed>|null  $request
     * @param  array<mixed>|null  $response
     */
    public static function write(?Payment $payment, PaymentLogType $type, ?array $request, ?array $response, ?int $httpStatus): void
    {
        PaymentLog::query()->create([
            'payment_id' => $payment?->id,
            'type' => $type,
            'request' => $request === null ? null : self::kept($request, self::KEPT),
            'response' => $response === null ? null : self::kept($response, self::KEPT),
            'http_status' => $httpStatus,
        ]);
    }

    /**
     * @param  array<mixed>  $data
     * @param  array<mixed>  $shape
     * @return array<string, mixed>
     */
    private static function kept(array $data, array $shape): array
    {
        $kept = [];

        foreach ($shape as $key => $rule) {
            if (! is_string($key) || ! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];

            if (is_array($rule)) {
                if (is_array($value)) {
                    $kept[$key] = self::kept($value, $rule);
                }
            } elseif (($plain = self::plain($value)) !== null) {
                $kept[$key] = $plain;
            }
        }

        return $kept;
    }

    /**
     * Nilai sederhana yang boleh disimpan: teks (dipotong), angka, benar/salah, atau daftar nilai seperti itu, misalnya
     * pesan galat.
     *
     * @return scalar|list<scalar>|null
     */
    private static function plain(mixed $value): int|float|bool|string|array|null
    {
        if (! is_array($value)) {
            return self::scalar($value);
        }

        if (! array_is_list($value)) {
            return null;
        }

        return array_values(array_filter(array_map(self::scalar(...), $value), static fn (mixed $item): bool => $item !== null));
    }

    private static function scalar(mixed $value): int|float|bool|string|null
    {
        return match (true) {
            is_string($value) => mb_substr($value, 0, self::MAX_TEXT),
            is_int($value), is_float($value), is_bool($value) => $value,
            default => null,
        };
    }
}
