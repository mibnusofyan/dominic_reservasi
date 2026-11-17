<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use RuntimeException;

/**
 * Tagihan hasil hitungan ulang berbeda dari yang ditampilkan ke tamu, misalnya karena staf baru mengubah tarif.
 * Tamu perlu melihat rincian baru sebelum memesan.
 */
final class PriceChanged extends RuntimeException
{
    public function __construct(public readonly int $amountDue)
    {
        parent::__construct('Tagihan berubah menjadi '.$amountDue.'.');
    }
}
