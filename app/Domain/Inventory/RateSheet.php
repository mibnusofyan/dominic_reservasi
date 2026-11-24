<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lembar harga dan jatah per malam yang diatur staf: tarif sebuah kamar (RoomRateSheet) atau tarif extrabed sebuah
 * hotel (ExtrabedRateSheet). Kalender (RateCalendar) dan perubahan tarif (NightlyRates) bekerja sama untuk keduanya.
 */
interface RateSheet
{
    /**
     * Baris tarif lembar ini.
     *
     * @return Builder<covariant NightlyRate>
     */
    public function rates(): Builder;

    /**
     * Kolom pemilik untuk baris baru, misalnya ['room_id' => 5].
     *
     * @return array<string, int>
     */
    public function owner(): array;

    /**
     * Kamar atau hotel pemilik lembar ini, sebagai subjek jejak perubahan.
     */
    public function subject(): Model;

    /**
     * Hotel pemilik lembar ini, disimpan di jejak perubahannya supaya log aktivitas bisa disaring per hotel.
     */
    public function hotelId(): int;

    /**
     * Nama log jejak perubahannya di activity_log.
     */
    public function logName(): string;

    /**
     * Jumlah terjual per malam dari booking yang masih memegang stok.
     *
     * @param  string  $from  malam pertama, Y-m-d
     * @param  string  $to  malam terakhir (ikut dihitung), Y-m-d
     * @return array<string, int> per tanggal Y-m-d; malam tanpa penjualan boleh tidak ada
     */
    public function sold(string $from, string $to): array;
}
