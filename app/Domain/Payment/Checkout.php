<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Halaman bayar yang dibuat penyedia pembayaran untuk satu tagihan.
 */
final readonly class Checkout
{
    public function __construct(public string $url, public string $reference) {}
}
