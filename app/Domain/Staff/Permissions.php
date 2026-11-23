<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use Spatie\Permission\Models\Permission;

/**
 * Hak per modul yang bisa diberikan lewat posisi staf (matriks fitur E-21), dalam urutan menu panel admin. Daftarnya
 * ditulis di kode supaya hak modul baru, yang tidak ada di data impor (kode promo, ulasan), tetap bisa diberikan.
 *
 * Pengaturan staf, posisi, dan aturan yang berlaku untuk seluruh grup tidak termasuk: itu khusus super admin. Karena itu
 * staff.manage dari data impor, yang tidak dipakai posisi mana pun, juga tidak ditawarkan.
 */
final class Permissions
{
    /** @var array<string, string> nama permission => label di layar posisi */
    public const array MODULES = [
        'bookings.manage' => 'Booking',
        'members.manage' => 'Member',
        'promo-codes.manage' => 'Kode promo',
        'reviews.manage' => 'Ulasan',
        'rooms.manage' => 'Kamar, tipe kamar, serta harga dan jatah',
        'hotels.manage' => 'Konten beranda',
        'facilities.manage' => 'Fasilitas',
        'packages.manage' => 'Paket',
        'promos.manage' => 'Promo',
        'gallery.manage' => 'Galeri',
        'events.manage' => 'Event',
    ];

    /**
     * Membuat permission yang belum ada di database, misalnya hak modul yang baru ditambahkan setelah impor.
     *
     * @param  list<string>  $names
     */
    public static function ensure(array $names): void
    {
        foreach ($names as $name) {
            Permission::findOrCreate($name, 'staff');
        }
    }
}
