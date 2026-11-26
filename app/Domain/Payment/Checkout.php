<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Halaman bayar yang dibuat penyedia pembayaran untuk satu tagihan.
 */
final readonly class Checkout
{
    /**
     * @param  string|null  $reference  nomor rujukan penyedia untuk tagihan ini, bila ada
     * @param  int|null  $accountId  akun di payment_accounts yang membuat tagihan; kosong bila kredensialnya dari .env
     */
    public function __construct(
        public string $url,
        public ?string $reference = null,
        public ?int $accountId = null,
    ) {}
}
