<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use Illuminate\Http\Response;

/**
 * GET /mobile/return/{code}: tujuan callback_url Doku setelah tamu membayar booking aplikasi (keputusan M-09;
 * docs/mobile/KONTRAK-API.md §5.4). Halaman ini hanya mengarahkan kembali ke aplikasi dan tidak membaca atau mengubah
 * data; status pembayarannya diambil aplikasi lewat payment-status.
 */
final class PaymentReturnController
{
    public function __invoke(string $code): Response
    {
        return response()
            ->view('mobile.return', [
                'code' => $code,
                // Kode sudah dibatasi pola route, jadi aman dimasukkan ke alamat aplikasi.
                'appUrl' => str_replace('{code}', $code, (string) config('mobile.app_booking_url')),
            ])
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex');
    }
}
