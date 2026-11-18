<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Booking yang lewat batas bayar menjadi kedaluwarsa, sehingga stoknya kembali (matriks fitur C-16).
// Di server, penjadwal dijalankan cron setiap menit: php artisan schedule:run.
Schedule::command('bookings:expire')->everyMinute()->withoutOverlapping();

// Undangan ulasan sehari setelah tanggal check-out (matriks fitur D-07), dikirim pagi hari waktu hotel.
Schedule::command('reviews:invite')->dailyAt('10:00')->withoutOverlapping();
