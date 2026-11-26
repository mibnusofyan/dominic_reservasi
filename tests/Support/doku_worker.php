<?php

/*
 * Pekerja uji konkurensi pembayaran Doku (tests/Concurrency/BookingConcurrencyTest.php). Menyiapkan Laravel dan jawaban
 * Doku tiruan yang mencatat tagihan itu lunas, menulis "ready", menunggu berkas mulai supaya semua pekerja mulai
 * bersamaan, lalu menjalankan satu langkah dan menulis hasilnya sebagai JSON.
 *
 * Argumen: langkah ("check" untuk cek status Doku, "expire" untuk kedaluwarsa tanpa cek status), id tagihan, berkas
 * mulai.
 */

declare(strict_types=1);

use App\Domain\Booking\SettleBooking;
use App\Domain\Payment\Doku\DokuPayments;
use App\Domain\Payment\Payment;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $step, $paymentId, $startFile] = $argv;

// Kredensial sandbox tiruan, sama dengan tests/Pest.php; Doku tidak pernah benar-benar dipanggil.
config([
    'payment.doku.base_url' => 'https://api-sandbox.doku.com',
    'payment.doku.client_id' => 'BRN-0001-1700000000001',
    'payment.doku.secret_key' => 'SK-uji-bukan-rahasia-123',
]);

$payment = Payment::query()->findOrFail((int) $paymentId);
Http::fake(['*' => Http::response([
    'order' => ['invoice_number' => $payment->invoice_number, 'amount' => $payment->amount],
    'transaction' => ['status' => 'SUCCESS'],
    'channel' => ['id' => 'VIRTUAL_ACCOUNT_BCA'],
])]);
$doku = $app->make(DokuPayments::class);
$settle = $app->make(SettleBooking::class);

fwrite(STDOUT, "ready\n");

$deadline = microtime(true) + 30;
while (! file_exists($startFile) && microtime(true) < $deadline) {
    usleep(1000);
}

$result = match ($step) {
    'check' => ['result' => $doku->check($payment) ? 'paid' : 'unchanged'],
    'expire' => ['result' => 'expired', 'count' => $settle->expireOverdue()],
    default => ['result' => 'unknown-step'],
};

fwrite(STDOUT, (string) json_encode($result));
