<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Booking\Booking;
use App\Http\Api\Mobile\Support\InvoicePdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /mobile/invoice/{code}: invoice PDF booking lunas untuk dibuka di browser HP (docs/mobile/KONTRAK-API.md §5.5).
 * Alamatnya bertanda tangan dan berlaku sebentar (AppLinks::invoiceUrl), dibuat hanya untuk pemilik booking lewat detail
 * booking ber-token, seperti tautan invoice di email situs. Booking yang belum lunas dijawab 404.
 */
final class InvoicePageController
{
    public function __invoke(string $code): Response
    {
        $booking = Booking::query()->where('code', $code)->with(InvoicePdf::WITH)->first();

        abort_if($booking === null || ! InvoicePdf::isAvailable($booking), 404);

        return InvoicePdf::download($booking);
    }
}
