<?php

declare(strict_types=1);

namespace App\Domain\Hotel;

use LogicException;

/**
 * Hotel yang sedang dilayani pada request ini, ditentukan dari nama host oleh ResolveHotel.
 * Kosong berarti request datang ke situs grup (landing), bukan ke situs salah satu hotel.
 */
final class CurrentHotel
{
    private ?Hotel $hotel = null;

    public function set(?Hotel $hotel): void
    {
        $this->hotel = $hotel;
    }

    public function get(): ?Hotel
    {
        return $this->hotel;
    }

    public function isLanding(): bool
    {
        return $this->hotel === null;
    }

    /**
     * Untuk kode yang hanya boleh berjalan di situs hotel.
     */
    public function require(): Hotel
    {
        if ($this->hotel === null) {
            throw new LogicException('Request ini tidak berada di situs hotel.');
        }

        return $this->hotel;
    }
}
