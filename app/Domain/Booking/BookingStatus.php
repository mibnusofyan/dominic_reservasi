<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Status booking. Ringkasan untuk tampilan dan untuk perhitungan stok;
 * catatan tiap tagihan ada di tabel payments.
 */
enum BookingStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * Status yang masih memegang kamar, extrabed, dan kuota promo.
     * Booking di luar status ini otomatis berhenti dihitung sebagai terjual.
     *
     * @return list<self>
     */
    public static function holdingInventory(): array
    {
        return [self::Pending, self::Paid];
    }

    public function holdsInventory(): bool
    {
        return in_array($this, self::holdingInventory(), true);
    }
}
