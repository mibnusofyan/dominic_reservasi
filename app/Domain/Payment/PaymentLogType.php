<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Jenis catatan komunikasi dengan penyedia pembayaran.
 */
enum PaymentLogType: string
{
    case Create = 'create';
    case StatusCheck = 'status_check';
    case Notification = 'notification';
}
