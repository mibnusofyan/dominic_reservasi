<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use RuntimeException;

/**
 * Tagihan tidak bisa dibuat: penyedia pembayaran belum diatur, tidak bisa dihubungi, atau menolak permintaan.
 */
final class PaymentUnavailable extends RuntimeException {}
