<?php

/*
 * Pekerja uji konkurensi (tests/Concurrency/BookingConcurrencyTest.php). Menyiapkan Laravel dan isian booking,
 * menulis "ready", menunggu berkas mulai supaya semua pekerja mulai bersamaan, lalu membuat booking dan menulis
 * hasilnya sebagai JSON.
 *
 * Argumen: id member, id kamar, tanggal check-in, jumlah malam, tagihan yang diharapkan, kode promo ("-" bila tanpa
 * kode), berkas mulai.
 */

declare(strict_types=1);

use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookingUnavailable;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Catalog\Room;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $memberId, $roomId, $checkIn, $nights, $amount, $promoCode, $startFile] = $argv;

$member = Member::query()->findOrFail((int) $memberId);
$room = Room::query()->with('hotel')->findOrFail((int) $roomId);
$request = new BookingRequest(
    hotel: $room->hotel,
    room: $room,
    stay: new Stay(CarbonImmutable::parse($checkIn), (int) $nights, 1, 1),
    extrabeds: 0,
    pickupPoint: null,
    specialRequest: null,
    guestName: 'Tamu Konkurensi',
    guestPhone: '081234567890',
    expectedAmount: (int) $amount,
    promoCode: $promoCode === '-' ? null : $promoCode,
);
$bookings = $app->make(PlaceBooking::class);

fwrite(STDOUT, "ready\n");

$deadline = microtime(true) + 30;
while (! file_exists($startFile) && microtime(true) < $deadline) {
    usleep(1000);
}

try {
    $payment = $bookings->place($member, $request);
    $result = ['result' => 'booked', 'code' => $payment->booking->code];
} catch (BookingUnavailable $exception) {
    $result = ['result' => 'unavailable', 'reason' => $exception->reason];
}

fwrite(STDOUT, (string) json_encode($result));
