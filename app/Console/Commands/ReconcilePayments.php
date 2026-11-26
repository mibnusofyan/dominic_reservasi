<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Payment\Doku\DokuPayments;
use Illuminate\Console\Command;

/**
 * Dijalankan penjadwal setiap lima menit (routes/console.php), untuk pembayaran Doku yang notifikasinya tidak sampai.
 * Sistem lama hanya mengandalkan cek status yang dipicu dari alamat publik, sepuluh tagihan sekali jalan.
 */
final class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Menanyakan status tagihan Doku yang masih menunggu, lalu melunasi booking yang sudah dibayar.';

    public function handle(DokuPayments $payments): int
    {
        $this->info('Booking lunas lewat cek status: '.$payments->reconcilePending());

        return self::SUCCESS;
    }
}
