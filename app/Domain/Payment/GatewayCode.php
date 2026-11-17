<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Penyedia pembayaran.
 */
enum GatewayCode: string
{
    case Doku = 'doku';

    /** Pembayaran tiruan untuk lokal dan tes (config/payment.php); tidak pernah dipakai di produksi. */
    case Fake = 'fake';
}
