<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Penyedia pembayaran.
 */
enum GatewayCode: string
{
    case Doku = 'doku';
}
