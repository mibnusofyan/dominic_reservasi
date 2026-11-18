<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Invoice PDF booking yang sudah lunas (RENCANA-REWRITE.md Fase 5). Alamatnya bertanda tangan (middleware
 * signed:relative), jadi bisa dibuka dari email tanpa masuk, dan kode booking saja tidak cukup untuk membukanya.
 * Hanya di situs hotel booking itu.
 */
final class InvoiceController extends Controller
{
    public function __invoke(CurrentHotel $currentHotel, string $code): Response
    {
        $booking = Booking::query()
            ->where('code', $code)
            ->where('hotel_id', $currentHotel->require()->id)
            ->where('status', BookingStatus::Paid)
            ->with(['hotel', 'rooms', 'nights', 'discounts.promoCode', 'payments'])
            ->first();

        abort_if($booking === null, 404);

        return Pdf::loadView('booking.invoice', [
            'booking' => $booking,
            'payment' => $booking->payments
                ->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Paid)
                ->sortByDesc('id')
                ->first(),
        ])
            // Hanya huruf yang dipakai yang ditanam; tanpa ini setiap invoice membawa DejaVu Sans utuh (sekitar 850 KB).
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper('a4')
            ->stream('invoice-'.$booking->code.'.pdf');
    }
}
