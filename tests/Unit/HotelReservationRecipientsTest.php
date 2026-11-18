<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;

it('memilih alamat penerima email booking untuk staf hotel', function (?string $reservation, ?string $email, array $expected): void {
    $hotel = (new Hotel)->forceFill(['reservation_email' => $reservation, 'email' => $email]);

    expect($hotel->reservationRecipients())->toBe($expected);
})->with([
    'satu alamat reservasi' => ['reservasi@hotel.test', 'info@hotel.test', ['reservasi@hotel.test']],
    'beberapa alamat seperti data situs lama' => ['satu@hotel.test,dua@hotel.test,tiga@hotel.test', 'info@hotel.test', ['satu@hotel.test', 'dua@hotel.test', 'tiga@hotel.test']],
    'spasi, titik koma, dan alamat ganda' => [' satu@hotel.test ; dua@hotel.test,, SATU@hotel.test ', null, ['satu@hotel.test', 'dua@hotel.test']],
    'alamat tidak sah dilewati' => ['bukan-email,dua@hotel.test', null, ['dua@hotel.test']],
    'tanpa alamat reservasi yang sah' => ['bukan-email', 'info@hotel.test', ['info@hotel.test']],
    'alamat reservasi kosong' => [null, 'info@hotel.test', ['info@hotel.test']],
    'keduanya kosong' => ['', null, []],
]);
