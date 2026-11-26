<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Booking\Booking;

/**
 * Penyedia pembayaran yang membuat halaman bayar untuk sebuah tagihan. Implementasinya dipilih lewat
 * config/payment.php: tiruan untuk lokal dan tes, Doku untuk staging dan produksi.
 */
interface PaymentGateway
{
    public function code(): GatewayCode;

    /**
     * Apakah tagihan untuk hotel ini bisa dibuat, diperiksa sebelum booking ditulis supaya booking tidak dibuat lalu
     * langsung gagal.
     */
    public function isConfigured(int $hotelId): bool;

    /**
     * @throws PaymentUnavailable bila penyedia tidak bisa dihubungi atau menolak tagihan
     */
    public function createCheckout(Payment $payment, Booking $booking): Checkout;
}
