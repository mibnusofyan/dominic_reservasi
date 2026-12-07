<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tiruan kecil database sistem lama untuk tes legacy:import.
 *
 * Hanya memuat tabel dan kolom yang dibaca impor. Isinya data karangan yang sengaja
 * memuat kasus bermasalah dari data asli: email ganda, kode booking ganda, detail yatim,
 * baris tertinggal, kamar terhapus, harga ganda, dan tanggal nol.
 */
final class LegacyFixture
{
    /** Kolom per tabel: i = integer, d = tanggal, t = tanggal dan jam, s = teks. */
    private const array TABLES = [
        'hotel' => ['id' => 'i', 'hotel_name' => 's', 'hotel_alias' => 's', 'deskripsi' => 's', 'address' => 's', 'email_hotel' => 's',
            'email_reservasi' => 's', 'telepon_hotel' => 's', 'handphone_hotel' => 's', 'wa_pentugas' => 's', 'link_maps' => 's',
            'link_facebook' => 's', 'facebook' => 's', 'link_twitter' => 's', 'twitter' => 's', 'link_instagram' => 's', 'instagram' => 's',
            'link_youtube' => 's', 'youtube' => 's', 'link_url' => 's', 'created_at' => 't', 'updated_at' => 't',
            'logo' => 's', 'icon' => 's', 'images_landing' => 's'],
        'room_img' => ['id_room' => 'i', 'link' => 's'],
        'country' => ['id' => 'i', 'iso' => 's', 'iso3' => 's', 'nicename' => 's', 'phonecode' => 's'],
        'doku_account' => ['id' => 'i', 'clinet_id' => 's', 'secret_key' => 's', 'expayed' => 's', 'fee' => 'i'],
        'posisi' => ['id_position' => 'i', 'name_position' => 's'],
        'hak_akses' => ['id_position' => 'i', 'super_admin' => 's', 'akses_event' => 's', 'akses_booking' => 's', 'akses_staff' => 's',
            'akses_gallery' => 's', 'akses_facilities' => 's', 'akses_packages' => 's', 'akses_promo' => 's', 'akses_member' => 's',
            'akses_room' => 's', 'akses_hotel' => 's'],
        'petugas' => ['id' => 'i', 'first_name' => 's', 'last_name' => 's', 'email' => 's', 'gender' => 's', 'birth_date' => 'd',
            'address' => 's', 'id_position' => 'i', 'photo' => 's'],
        'staf_hotel' => ['id' => 'i', 'staf_id' => 'i', 'hotel_id' => 'i', 'created_at' => 't', 'updated_at' => 't'],
        'member' => ['id' => 'i', 'join_date' => 'd', 'email' => 's', 'password' => 's', 'first_name' => 's', 'last_name' => 's',
            'id_country' => 's', 'no_tlp' => 's', 'provider' => 's', 'id_sosial' => 's', 'avatar' => 's', 'subscribe' => 's', 'updated_at' => 't'],
        'room_type' => ['id' => 'i', 'hotel_id' => 'i', 'name' => 's', 'no_urut' => 'i'],
        'rooms' => ['id_room' => 'i', 'id_room_type' => 'i', 'room_name' => 's', 'hotel_id' => 'i', 'bed_capacity' => 'i', 'bed_type' => 's',
            'meal' => 's', 'wifi' => 'i', 'price_idr' => 'i', 'add_bed' => 'i', 'rooms_qty' => 'i', 'room_description' => 's',
            'is_smoking' => 's', 'sorting' => 's'],
        'rooms_price' => ['id' => 'i', 'id_room' => 'i', 'date' => 'd', 'price' => 'i', 'qty' => 'i'],
        'extrabed' => ['id' => 'i', 'hotel_id' => 'i', 'price' => 'i', 'qty' => 'i'],
        'extrabed_price' => ['id' => 'i', 'hotel_id' => 'i', 'date' => 'd', 'price' => 'i', 'qty' => 'i'],
        'reservasi' => ['id' => 'i', 'kode_unik' => 's', 'hotel_id' => 'i', 'id_member' => 'i', 'date_checkin' => 'd', 'date_checkout' => 'd',
            'qty_guest' => 'i', 'fee_booking' => 'i', 'discount' => 'i', 'total_price' => 'i', 'payment_type' => 's', 'payment_url' => 's',
            'date_expayed' => 't', 'payment_status' => 's', 'transaction_id' => 's', 'extrabed' => 'i', 'price_extrabed' => 'i',
            'pik_up' => 's', 'keterangan' => 's', 'created_at' => 't', 'updated_at' => 't'],
        'overview' => ['id' => 'i', 'hotel_id' => 'i', 'title_en' => 's', 'title_indo' => 's', 'deskripsi_en' => 's', 'deskripsi_indo' => 's', 'image_1' => 's', 'image_2' => 's'],
        'home_conten' => ['id' => 'i', 'hotel_id' => 'i', 'title_galery_in' => 's', 'title_galery_en' => 's', 'title_favorite_in' => 's',
            'title_favorite_en' => 's', 'title_awesome_in' => 's', 'title_awesome_en' => 's', 'title_news_in' => 's', 'title_news_en' => 's',
            'title_review_in' => 's', 'title_review_en' => 's'],
        'slider_home' => ['id' => 'i', 'hotel_id' => 'i', 'title_en' => 's', 'title_indo' => 's', 'deskripsi_en' => 's', 'deskripsi_indo' => 's', 'image' => 's'],
        'fasilitas' => ['id' => 'i', 'hotel_id' => 'i', 'order' => 'i', 'name' => 's', 'desc' => 's', 'img' => 's'],
        'paket' => ['id' => 'i', 'hotel_id' => 'i', 'order' => 'i', 'name' => 's', 'desc' => 's', 'img' => 's'],
        'promo' => ['id' => 'i', 'hotel_id' => 'i', 'order' => 'i', 'name' => 's', 'desc' => 's', 'img' => 's'],
        'category_galery' => ['id' => 'i', 'id_hotel' => 'i', 'nama_category' => 's', 'sub_category' => 'i'],
        'gallery' => ['id' => 'i', 'hotel_id' => 'i', 'id_category' => 'i', 'name' => 's', 'desc' => 's', 'sort_order' => 'i', 'img' => 's'],
        'event' => ['id_event' => 'i', 'hotel_id' => 'i', 'title' => 's', 'content' => 's', 'date_begining' => 'd', 'date_end' => 'd', 'id_petugas' => 'i', 'img' => 's'],
        'reservasi_detail' => ['id' => 'i', 'id_reservasi' => 'i', 'id_room' => 'i', 'bed_type' => 's', 'date_checkin' => 'd',
            'date_checkout' => 'd', 'qty_room' => 'i', 'harga' => 'i'],
    ];

    /**
     * Mengarahkan koneksi "legacy" ke database tiruan, lalu membuat ulang tabel dan isinya.
     */
    public static function create(): void
    {
        config(['database.connections.legacy' => array_merge(
            (array) config('database.connections.'.config('database.default')),
            ['database' => 'dominic_legacy_test', 'strict' => false],
        )]);
        DB::purge('legacy');

        $schema = Schema::connection('legacy');

        foreach (self::TABLES as $table => $columns) {
            $schema->dropIfExists($table);
            $schema->create($table, function (Blueprint $blueprint) use ($columns): void {
                foreach ($columns as $name => $type) {
                    match ($type) {
                        'i' => $blueprint->integer($name)->nullable(),
                        'd' => $blueprint->date($name)->nullable(),
                        't' => $blueprint->dateTime($name)->nullable(),
                        default => $blueprint->text($name)->nullable(),
                    };
                }
            });
        }

        foreach (self::rows() as $table => $rows) {
            foreach ($rows as $row) {
                DB::connection('legacy')->table($table)->insert($row + array_fill_keys(array_keys(self::TABLES[$table]), null));
            }
        }
    }

    public static function drop(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::connection('legacy')->dropIfExists($table);
        }
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private static function rows(): array
    {
        $paid = ['hotel_id' => 1, 'payment_type' => 'Doku Payment', 'qty_guest' => 2, 'fee_booking' => 0, 'discount' => 0, 'extrabed' => 0, 'price_extrabed' => 0];

        return [
            'hotel' => [
                ['id' => 1, 'hotel_name' => 'Hotel Satu', 'hotel_alias' => 'DM', 'logo' => 'logo.png', 'link_url' => 'https://Satu.Example.test/', 'telepon_hotel' => '0281 123456',
                    'link_instagram' => 'https://instagram.example/satu', 'instagram' => '@satu', 'created_at' => '2023-01-01 00:00:00',
                    'deskripsi' => '<p>Hotel di pusat kota.</p>'],
                ['id' => 5, 'hotel_name' => 'Hotel Lima', 'hotel_alias' => 'Viena', 'link_url' => 'https://lima.example.test/', 'created_at' => '2023-01-01 00:00:00',
                    // Isian media sosial seperti di data lama: nama akun, beranda jejaring, dan teks biasa.
                    'link_facebook' => 'https://www.facebook.com/', 'facebook' => 'Hotel Lima', 'link_twitter' => '@HotelLima',
                    'link_instagram' => 'hotellima.official', 'instagram' => 'hotellima.official', 'link_youtube' => 'Hotel Lima Official'],
                ['id' => 10, 'hotel_name' => 'All Hotel', 'hotel_alias' => 'all', 'link_url' => null],
            ],
            'room_img' => [
                ['id_room' => 1, 'link' => 'kamar-a.png'],
                ['id_room' => 1, 'link' => 'kamar-b.png'],
                ['id_room' => 1, 'link' => 'hilang.png'],
                ['id_room' => 1, 'link' => '../rahasia.png'],
                // Ditolak: nama berekstensi ganda yang bisa dijalankan, dan berkas yang isinya bukan gambar.
                ['id_room' => 1, 'link' => 'kamar.php.png'],
                ['id_room' => 1, 'link' => 'bukan-gambar.png'],
                ['id_room' => 555, 'link' => 'kamar-a.png'],
            ],
            'country' => [['id' => 100, 'iso' => 'ID', 'iso3' => 'IDN', 'nicename' => 'Indonesia', 'phonecode' => '62']],
            'doku_account' => [['id' => 1, 'clinet_id' => 'CLIENT-TIRUAN', 'secret_key' => 'RAHASIA-TIRUAN', 'expayed' => '30', 'fee' => 0]],
            'posisi' => [['id_position' => 1, 'name_position' => 'Admin'], ['id_position' => 2, 'name_position' => 'GaleriPromo']],
            'hak_akses' => [
                ['id_position' => 1, 'super_admin' => 'on', 'akses_booking' => 'on'],
                ['id_position' => 2, 'akses_gallery' => 'on', 'akses_promo' => 'on'],
            ],
            'petugas' => [
                ['id' => 1, 'first_name' => 'Staf', 'last_name' => 'Satu', 'email' => 'Staf1@Example.test', 'gender' => 'L', 'birth_date' => '1990-01-01', 'id_position' => 1],
                ['id' => 2, 'first_name' => 'Staf', 'last_name' => 'Dua', 'email' => 'staf2@example.test', 'gender' => 'P', 'birth_date' => '1991-01-01', 'id_position' => 2],
            ],
            'staf_hotel' => [
                ['id' => 1, 'staf_id' => 2, 'hotel_id' => 1],
                ['id' => 2, 'staf_id' => 2, 'hotel_id' => 1],
                ['id' => 3, 'staf_id' => 2, 'hotel_id' => 10],
            ],
            'member' => [
                // 1 dan 2 memakai email yang sama; 2 punya booking lunas, jadi 2 menjadi akun utama.
                ['id' => 1, 'join_date' => '2024-01-01', 'email' => 'tamu@example.test', 'password' => str_repeat('a', 32), 'first_name' => 'Tamu',
                    'last_name' => 'Lama', 'id_country' => '100', 'no_tlp' => '081200000001', 'provider' => 'google', 'id_sosial' => 'google-1', 'subscribe' => 'subscribe'],
                ['id' => 2, 'join_date' => '2024-02-01', 'email' => ' Tamu@Example.test', 'password' => null, 'first_name' => 'Tamu', 'last_name' => 'Utama',
                    'id_country' => '100', 'no_tlp' => '0', 'provider' => 'google', 'id_sosial' => 'google-2', 'subscribe' => 'on_subscribe'],
                ['id' => 3, 'join_date' => '2024-03-01', 'email' => 'lain@example.test', 'password' => '', 'first_name' => 'Tamu', 'last_name' => 'Lain',
                    'id_country' => '0', 'provider' => 'facebook', 'id_sosial' => 'fb-3', 'subscribe' => 'subscribe'],
                ['id' => 4, 'join_date' => '2024-04-01', 'email' => null, 'first_name' => 'Tanpa', 'last_name' => 'Email', 'subscribe' => 'subscribe'],
                // 5 dan 6 memakai ID Google yang sama dengan email berbeda: tidak ada yang ditautkan.
                ['id' => 5, 'join_date' => '2024-05-01', 'email' => 'ganda-a@example.test', 'first_name' => 'Ganda', 'last_name' => 'A',
                    'provider' => 'google', 'id_sosial' => 'google-ganda', 'subscribe' => 'subscribe'],
                ['id' => 6, 'join_date' => '2024-06-01', 'email' => 'ganda-b@example.test', 'first_name' => 'Ganda', 'last_name' => 'B',
                    'provider' => 'google', 'id_sosial' => 'google-ganda', 'subscribe' => 'subscribe'],
            ],
            'room_type' => [['id' => 1, 'hotel_id' => 1, 'name' => 'Deluxe', 'no_urut' => 1]],
            'rooms' => [
                ['id_room' => 1, 'id_room_type' => 1, 'room_name' => 'Deluxe Double', 'hotel_id' => 1, 'bed_capacity' => 2, 'bed_type' => '["Double"]',
                    'meal' => 'Breakfast', 'wifi' => 1, 'price_idr' => 400000, 'add_bed' => 1, 'rooms_qty' => 5, 'is_smoking' => 'No Smoking', 'sorting' => 'B',
                    // Deskripsi dari editor lama berisi HTML, dengan baris baru sumber yang hanya spasi.
                    'room_description' => "<p>Standard 2 Bed (Room Only)<br />\r\nLuas Kamar 20m</p>"],
                ['id_room' => 2, 'id_room_type' => 1, 'room_name' => 'Deluxe Twin', 'hotel_id' => 1, 'bed_capacity' => 2, 'bed_type' => '["Twin"]',
                    'meal' => 'No Free Food', 'wifi' => 0, 'price_idr' => 350000, 'add_bed' => 0, 'rooms_qty' => 3, 'is_smoking' => 'Smoking', 'sorting' => 'A',
                    'room_description' => "Kamar luas\r\nBalkon & taman"],
            ],
            'rooms_price' => [
                ['id' => 1, 'id_room' => 1, 'date' => '2026-09-20', 'price' => 400000, 'qty' => 3],
                ['id' => 2, 'id_room' => 1, 'date' => '2026-09-21', 'price' => 400000, 'qty' => 4],
                // Ganda untuk malam yang sama: baris terbaru (id 3) yang dipakai.
                ['id' => 3, 'id_room' => 1, 'date' => '2026-09-21', 'price' => 450000, 'qty' => 2],
                ['id' => 4, 'id_room' => 1, 'date' => '2026-09-22', 'price' => null, 'qty' => 5],
                ['id' => 5, 'id_room' => 1, 'date' => '2050-01-01', 'price' => 400000, 'qty' => 5],
                ['id' => 6, 'id_room' => 2, 'date' => '2026-09-20', 'price' => 350000, 'qty' => -1],
            ],
            'extrabed' => [['id' => 1, 'hotel_id' => 1, 'price' => 200000, 'qty' => 10]],
            'extrabed_price' => [
                ['id' => 1, 'hotel_id' => 1, 'date' => '2026-09-20', 'price' => 200000, 'qty' => 4],
                ['id' => 2, 'hotel_id' => 1, 'date' => '2020-01-01', 'price' => 200000, 'qty' => 4],
            ],
            'reservasi' => [
                ['id' => 10, 'kode_unik' => 'DM-00010', 'id_member' => 2, 'date_checkin' => '2026-09-20', 'date_checkout' => '2026-09-22', 'total_price' => 800000,
                    'payment_status' => 'Berhasil', 'transaction_id' => 'DM-00010', 'pik_up' => 'stasiun', 'date_expayed' => '2026-09-01 10:30:00',
                    'created_at' => '2026-09-01 10:00:00', 'updated_at' => '2026-09-01 10:05:00'] + $paid,
                // Kode ganda dan milik member yang digabung.
                ['id' => 11, 'kode_unik' => 'DM-00010', 'id_member' => 1, 'date_checkin' => '2026-09-20', 'date_checkout' => '2026-09-21', 'total_price' => 400000,
                    'payment_status' => 'Expired', 'transaction_id' => 'DM-00010', 'created_at' => '2026-09-02 10:00:00'] + $paid,
                // Baris tertinggal: tanpa tagihan, tanpa tanggal, tanpa detail.
                ['id' => 12, 'kode_unik' => 'DM-00012', 'hotel_id' => 1, 'id_member' => 3, 'payment_type' => null, 'payment_status' => 'Pending',
                    'created_at' => '2026-09-03 10:00:00'],
                // Menunjuk kamar yang sudah dihapus, punya potongan voucher lama, dan tanggal kedaluwarsa nol.
                ['id' => 13, 'kode_unik' => 'DM-00013', 'id_member' => 3, 'date_checkin' => '2026-09-21', 'date_checkout' => '2026-09-22', 'total_price' => 300000,
                    'payment_status' => 'Pending', 'transaction_id' => null, 'date_expayed' => '0000-00-00 00:00:00',
                    'created_at' => '2026-09-04 10:00:00'] + ['discount' => 50000] + $paid,
            ],
            'overview' => [['id' => 1, 'hotel_id' => 1, 'title_en' => 'Welcome', 'title_indo' => 'Selamat datang', 'deskripsi_en' => 'About us', 'deskripsi_indo' => '']],
            'home_conten' => [['id' => 1, 'hotel_id' => 1, 'title_galery_in' => 'Galeri', 'title_galery_en' => 'Gallery', 'title_news_in' => 'Berita']],
            'slider_home' => [
                ['id' => 1, 'hotel_id' => 1, 'title_en' => 'Stay', 'title_indo' => 'Menginap', 'image' => 'slide.png',
                    'deskripsi_indo' => '<p>Kamar nyaman<br>di pusat kota</p>', 'deskripsi_en' => 'Cozy rooms'],
                ['id' => 2, 'hotel_id' => 1, 'title_en' => null, 'title_indo' => null],
                ['id' => 3, 'hotel_id' => 10, 'title_en' => 'All', 'title_indo' => 'Semua'],
            ],
            'fasilitas' => [['id' => 1, 'hotel_id' => 1, 'order' => 2, 'name' => 'Kolam renang', 'desc' => 'Buka setiap hari']],
            'paket' => [['id' => 1, 'hotel_id' => 1, 'order' => 1, 'name' => 'Paket rapat', 'desc' => "<p>Ruang rapat<br />\r\nMakan siang</p>"]],
            'category_galery' => [
                // Anak ditulis lebih dulu daripada induknya.
                ['id' => 1, 'id_hotel' => 1, 'nama_category' => 'Kamar Deluxe', 'sub_category' => 2],
                ['id' => 2, 'id_hotel' => 1, 'nama_category' => 'Kamar', 'sub_category' => 0],
                ['id' => 3, 'id_hotel' => 1, 'nama_category' => 'Induk hilang', 'sub_category' => 77],
            ],
            'gallery' => [
                ['id' => 1, 'hotel_id' => null, 'id_category' => 1, 'name' => 'Foto kamar', 'desc' => '<p>&nbsp;</p>', 'sort_order' => 3, 'img' => 'foto.png'],
                ['id' => 2, 'hotel_id' => 1, 'id_category' => 55, 'name' => 'Tanpa kategori', 'desc' => '', 'sort_order' => 1],
                ['id' => 3, 'hotel_id' => 1, 'id_category' => 1, 'name' => '1', 'desc' => '', 'sort_order' => 4, 'img' => '1700000000pintu.php.jpg'],
            ],
            'event' => [['id_event' => 1, 'hotel_id' => 1, 'title' => 'Malam tahun baru', 'content' => "<p>Acara malam&nbsp;tahun baru</p>\r\n<p>Mulai pukul 19.00</p>",
                'date_begining' => '2026-12-31', 'date_end' => '2027-01-01', 'id_petugas' => 42]],
            'reservasi_detail' => [
                ['id' => 100, 'id_reservasi' => 10, 'id_room' => 1, 'bed_type' => '["Double"]', 'date_checkin' => '2026-09-20', 'date_checkout' => '2026-09-22', 'qty_room' => 2, 'harga' => 400000],
                ['id' => 101, 'id_reservasi' => 11, 'id_room' => 1, 'bed_type' => '["Single"]', 'date_checkin' => '2026-09-20', 'date_checkout' => '2026-09-21', 'qty_room' => 1, 'harga' => 400000],
                ['id' => 102, 'id_reservasi' => 13, 'id_room' => 99, 'bed_type' => '[""]', 'date_checkin' => '2026-09-21', 'date_checkout' => '2026-09-22', 'qty_room' => 1, 'harga' => 350000],
                // Detail yatim.
                ['id' => 103, 'id_reservasi' => 999, 'id_room' => 1, 'bed_type' => '["Double"]', 'date_checkin' => '2026-01-01', 'date_checkout' => '2026-01-02', 'qty_room' => 1, 'harga' => 400000],
            ],
        ];
    }
}
