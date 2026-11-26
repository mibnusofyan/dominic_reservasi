<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Payment\Doku\DokuAccounts;
use App\Domain\Payment\Doku\DokuPayments;
use App\Domain\Payment\Doku\DokuSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi pembayaran dari Doku (bootstrap/app.php). Keasliannya diperiksa lewat tanda tangan dengan secret key akun
 * pemilik Client-Id; Request-Target-nya adalah path alamat ini. Notifikasi asli dijawab 200 setelah diproses, termasuk
 * untuk tagihan yang tidak dikenal, supaya Doku tidak mengirimnya berulang. Bila pemrosesannya gagal, jawabannya 500 dan
 * Doku mengirim ulang, yang aman karena pelunasannya hanya terjadi sekali.
 */
final class DokuNotificationController extends Controller
{
    public function __invoke(Request $request, DokuAccounts $accounts, DokuPayments $payments): Response
    {
        $clientId = (string) $request->headers->get('Client-Id', '');
        $credentials = $clientId === '' ? null : $accounts->forClientId($clientId);
        $body = $request->getContent();

        $authentic = $credentials !== null && DokuSignature::verify(
            (string) $request->headers->get('Signature', ''),
            $clientId,
            (string) $request->headers->get('Request-Id', ''),
            (string) $request->headers->get('Request-Timestamp', ''),
            $request->getPathInfo(),
            $body,
            $credentials->secretKey,
        );

        if (! $authentic) {
            Log::warning('Notifikasi Doku ditolak: Client-Id atau tanda tangannya tidak cocok.');

            return response('', 401);
        }

        $notification = json_decode($body, true);

        if (! is_array($notification)) {
            Log::warning('Notifikasi Doku ditolak: isinya bukan JSON.');

            return response('', 400);
        }

        $payments->notified($notification);

        return response('OK');
    }
}
