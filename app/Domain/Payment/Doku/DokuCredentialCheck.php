<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;

/**
 * Mencoba kredensial Doku sebelum disimpan: cek status bertanda tangan untuk nomor tagihan acak yang pasti tidak ada.
 * Doku menjawab "tidak ditemukan" (404, data_not_found) bila Client-Id dikenal dan tanda tangannya sah, dan menolak
 * Client-Id atau tanda tangan yang salah (400, invalid_client_id atau invalid_signature). Permintaan ini hanya membaca.
 *
 * Kredensial dicoba ke alamat API di config/payment.php: sandbox di lokal dan staging, API produksi di produksi. Di luar
 * produksi, API produksi tidak pernah dipanggil.
 */
final class DokuCredentialCheck
{
    public function __construct(private readonly DokuClient $client) {}

    public function check(DokuCredentials $credentials): DokuCredentialVerdict
    {
        if (! app()->isProduction() && DokuAccounts::usesProductionHost()) {
            return DokuCredentialVerdict::ProductionHostRefused;
        }

        try {
            $response = $this->client->get($credentials, DokuPayments::STATUS_PATH.'UJI-KREDENSIAL-'.Str::upper(Str::random(12)));
        } catch (ConnectionException) {
            return DokuCredentialVerdict::Unreachable;
        }

        $code = data_get($response->json(), 'error.code');

        return match (true) {
            $response->status() === 404 && $code === 'data_not_found' => DokuCredentialVerdict::Accepted,
            $code === 'invalid_client_id' => DokuCredentialVerdict::UnknownClient,
            $code === 'invalid_signature' => DokuCredentialVerdict::WrongSecret,
            default => DokuCredentialVerdict::Unexpected,
        };
    }
}
