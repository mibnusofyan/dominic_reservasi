<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Booking\Booking;

/**
 * Pengganti sambungan Doku sampai sambungannya dipasang bersama kredensial sandbox. Checkout menolak dengan pesan
 * pembayaran belum tersedia, tanpa membuat booking.
 */
final class UnconfiguredGateway implements PaymentGateway
{
    public function code(): GatewayCode
    {
        return GatewayCode::Doku;
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function createCheckout(Payment $payment, Booking $booking): Checkout
    {
        throw new PaymentUnavailable('Sambungan Doku belum dipasang.');
    }
}
