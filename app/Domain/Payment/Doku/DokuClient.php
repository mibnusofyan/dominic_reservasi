<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Permintaan bertanda tangan ke API Doku. Isi permintaan dikirim persis seperti yang dihitung Digest-nya.
 */
final class DokuClient
{
    /**
     * @param  array<string, mixed>  $body
     *
     * @throws ConnectionException bila Doku tidak bisa dihubungi atau tidak menjawab tepat waktu
     */
    public function post(DokuCredentials $credentials, string $path, array $body): Response
    {
        return $this->send($credentials, $path, json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @throws ConnectionException bila Doku tidak bisa dihubungi atau tidak menjawab tepat waktu
     */
    public function get(DokuCredentials $credentials, string $path): Response
    {
        return $this->send($credentials, $path, null);
    }

    private function send(DokuCredentials $credentials, string $path, ?string $json): Response
    {
        $requestId = (string) Str::uuid();
        $timestamp = now('UTC')->format('Y-m-d\TH:i:s\Z');

        $request = Http::baseUrl(rtrim((string) config('payment.doku.base_url'), '/'))
            ->acceptJson()
            ->timeout((int) config('payment.doku.timeout'))
            ->withHeaders([
                'Client-Id' => $credentials->clientId,
                'Request-Id' => $requestId,
                'Request-Timestamp' => $timestamp,
                'Signature' => DokuSignature::make($credentials->clientId, $requestId, $timestamp, $path, $json, $credentials->secretKey),
            ]);

        return $json === null ? $request->get($path) : $request->withBody($json, 'application/json')->post($path);
    }
}
