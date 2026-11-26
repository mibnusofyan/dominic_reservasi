<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Perubahan akun pembayaran yang dicatat di jejak pengaturan pembayaran (log payment-settings).
 */
enum PaymentSettingsEvent: string
{
    /** Biaya admin atau batas bayar diubah. */
    case Updated = 'updated';
    case Created = 'created';
    case CredentialsReplaced = 'credentials';
    case Deactivated = 'deactivated';
    case Activated = 'activated';

    /**
     * Keterangan untuk panel admin, yang hanya berbahasa Indonesia.
     */
    public function description(): string
    {
        return match ($this) {
            self::Updated => 'Pengaturan pembayaran diubah',
            self::Created => 'Akun Doku ditambahkan',
            self::CredentialsReplaced => 'Kredensial Doku diganti',
            self::Deactivated => 'Akun Doku dinonaktifkan',
            self::Activated => 'Akun Doku diaktifkan',
        };
    }
}
