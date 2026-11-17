<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Kode booking acak dengan awalan kode hotel, misalnya DM-7K3QXM (matriks fitur C-17; menutup TL-03). Kode lama yang
 * berurutan (DM-01234) tetap berlaku. Hurufnya tanpa yang mudah tertukar (0/O, 1/I/L).
 */
final class BookingCodes
{
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const int LENGTH = 6;

    public function generate(string $hotelCode): string
    {
        do {
            $code = strtoupper($hotelCode).'-'.$this->random();
        } while (Booking::query()->where('code', $code)->exists());

        return $code;
    }

    private function random(): string
    {
        $characters = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $characters .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $characters;
    }
}
