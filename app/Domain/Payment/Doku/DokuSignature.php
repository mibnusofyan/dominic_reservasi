<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

use SensitiveParameter;

/**
 * Tanda tangan permintaan Doku (non-SNAP): HMAC-SHA256 atas Client-Id, Request-Id, Request-Timestamp, Request-Target,
 * dan Digest isi permintaan, dengan secret key akun. Request-Target adalah path tujuan: path API Doku untuk permintaan
 * kita, atau path alamat notifikasi kita untuk notifikasi dari Doku. Permintaan tanpa isi (GET) tidak memakai Digest.
 */
final class DokuSignature
{
    public static function digest(string $body): string
    {
        return base64_encode(hash('sha256', $body, true));
    }

    public static function make(
        string $clientId,
        string $requestId,
        string $timestamp,
        string $target,
        ?string $body,
        #[SensitiveParameter] string $secretKey,
    ): string {
        $component = "Client-Id:{$clientId}\nRequest-Id:{$requestId}\nRequest-Timestamp:{$timestamp}\nRequest-Target:{$target}";

        if ($body !== null) {
            $component .= "\nDigest:".self::digest($body);
        }

        return 'HMACSHA256='.base64_encode(hash_hmac('sha256', $component, $secretKey, true));
    }

    public static function verify(
        string $signature,
        string $clientId,
        string $requestId,
        string $timestamp,
        string $target,
        string $body,
        #[SensitiveParameter] string $secretKey,
    ): bool {
        return hash_equals(self::make($clientId, $requestId, $timestamp, $target, $body, $secretKey), $signature);
    }
}
