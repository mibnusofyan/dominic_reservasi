<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Perubahan status booking yang dicatat di jejak audit (matriks fitur E-26).
 */
enum BookingEvent: string
{
    case Created = 'created';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /** Doku menerima pembayaran yang tidak melunasi booking: tagihannya sudah ditutup atau nominalnya berbeda. */
    case PaymentUnsettled = 'payment_unsettled';

    /**
     * Keterangan untuk panel admin, yang hanya berbahasa Indonesia.
     */
    public function description(): string
    {
        return match ($this) {
            self::Created => 'Booking dibuat, menunggu pembayaran',
            self::Paid => 'Pembayaran diterima',
            self::Failed => 'Tagihan gagal',
            self::Expired => 'Batas bayar lewat',
            self::Cancelled => 'Dibatalkan staf hotel',
            self::PaymentUnsettled => 'Pembayaran diterima tanpa melunasi booking',
        };
    }
}
