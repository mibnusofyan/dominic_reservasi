<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invoice PDF booking lunas untuk aplikasi: dokumen yang sama dengan invoice situs (InvoiceController), dengan pilihan
 * render yang sama.
 */
final class InvoicePdf
{
    /** Relasi yang dibaca view booking.invoice. */
    public const array WITH = ['hotel', 'rooms', 'nights', 'discounts.promoCode', 'payments'];

    public static function isAvailable(Booking $booking): bool
    {
        return $booking->status === BookingStatus::Paid;
    }

    public static function download(Booking $booking): Response
    {
        $booking->loadMissing(self::WITH);

        return Pdf::loadView('booking.invoice', [
            'booking' => $booking,
            'payment' => $booking->payments
                ->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Paid)
                ->sortByDesc('id')
                ->first(),
        ])
            // Hanya huruf yang dipakai yang ditanam, seperti invoice situs.
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper('a4')
            ->download('invoice-'.$booking->code.'.pdf');
    }
}
