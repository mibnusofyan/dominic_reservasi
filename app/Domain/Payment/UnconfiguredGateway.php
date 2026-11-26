<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Booking\Booking;

/**
 * Penyedia pembayaran yang tidak dikenal di config/payment.php. Checkout menolak dengan pesan pembayaran belum
 * tersedia, tanpa membuat booking.
 */
final class UnconfiguredGateway implements PaymentGateway
{
    public function code(): GatewayCode
    {
        return GatewayCode::Doku;
    }

    public function isConfigured(int $hotelId): bool
    {
        return false;
    }

    public function createCheckout(Payment $payment, Booking $booking): Checkout
    {
        throw new PaymentUnavailable('Penyedia pembayaran tidak dikenal.');
    }
}
