<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Status satu tagihan.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Failed = 'failed';
}
