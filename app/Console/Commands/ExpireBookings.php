<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Booking\SettleBooking;
use App\Domain\Payment\Doku\DokuPayments;
use Illuminate\Console\Command;

/**
 * Dijalankan penjadwal setiap menit (routes/console.php). Sistem lama memicu kedaluwarsa dari alamat publik dan
 * tidak terjadwal (matriks fitur C-16). Tagihan Doku ditanyakan statusnya sekali lagi sebelum bookingnya kedaluwarsa,
 * supaya pembayaran di menit terakhir yang notifikasinya terlambat tetap melunasi booking.
 */
final class ExpireBookings extends Command
{
    protected $signature = 'bookings:expire';

    protected $description = 'Menandai booking yang lewat batas bayar sebagai kedaluwarsa, sehingga stoknya kembali.';

    public function handle(DokuPayments $doku, SettleBooking $settle): int
    {
        $this->info('Booking lunas lewat cek status: '.$doku->reconcileOverdue());
        $this->info('Booking kedaluwarsa: '.$settle->expireOverdue());

        return self::SUCCESS;
    }
}
