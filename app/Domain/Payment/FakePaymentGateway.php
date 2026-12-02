<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Booking\AppLinks;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSource;

/**
 * Pembayaran tiruan untuk lokal dan tes. Halaman bayarnya ada di situs ini sendiri (FakePaymentController) dan bisa
 * menandai tagihan lunas atau gagal lewat SettleBooking, jalur yang sama dengan notifikasi Doku kelak.
 *
 * Booking aplikasi mobile dibayar di browser HP tanpa sesi situs, jadi halaman tiruannya alamat bertanda tangan milik
 * API mobile (AppLinks).
 */
final class FakePaymentGateway implements PaymentGateway
{
    public function code(): GatewayCode
    {
        return GatewayCode::Fake;
    }

    public function isConfigured(int $hotelId): bool
    {
        return true;
    }

    public function createCheckout(Payment $payment, Booking $booking): Checkout
    {
        return new Checkout(
            $booking->source === BookingSource::Mobile
                ? AppLinks::fakePaymentUrl($payment)
                : route('payments.fake.show', ['invoice' => (string) $payment->invoice_number]),
            'FAKE-'.$payment->invoice_number,
        );
    }
}
