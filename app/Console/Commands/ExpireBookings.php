<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Booking\SettleBooking;
use Illuminate\Console\Command;

/**
 * Dijalankan penjadwal setiap menit (routes/console.php). Sistem lama memicu kedaluwarsa dari alamat publik dan
 * tidak terjadwal (matriks fitur C-16).
 */
final class ExpireBookings extends Command
{
    protected $signature = 'bookings:expire';

    protected $description = 'Menandai booking yang lewat batas bayar sebagai kedaluwarsa, sehingga stoknya kembali.';

    public function handle(SettleBooking $settle): int
    {
        $this->info('Booking kedaluwarsa: '.$settle->expireOverdue());

        return self::SUCCESS;
    }
}
