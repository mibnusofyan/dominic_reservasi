<?php

declare(strict_types=1);

use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Hotel\Slider;
use App\Domain\Inventory\RoomRate;

/**
 * Membuat kamar untuk sebuah hotel; atribut tambahan menimpa bawaannya.
 *
 * @param  array<string, mixed>  $attributes
 */
function roomFor(Hotel $hotel, array $attributes = []): Room
{
    $type = RoomType::query()->firstOrCreate(['hotel_id' => $hotel->id, 'name' => 'Deluxe']);

    return Room::query()->create($attributes + [
        'hotel_id' => $hotel->id,
        'room_type_id' => $type->id,
        'name' => 'Deluxe Double',
        'capacity' => 2,
        'bed_type' => BedType::Double,
        'includes_breakfast' => true,
        'has_wifi' => true,
        'base_price' => 400_000,
        'total_units' => 5,
        'sort_order' => 1,
    ]);
}

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
});

it('menampilkan bagian beranda yang punya isi, dengan judul dari hotel atau judul bawaan', function (): void {
    HotelContent::query()->create([
        'hotel_id' => $this->hotel->id,
        'overview_title' => ['id' => 'Sekilas hotel kami', 'en' => 'About our hotel'],
        'overview_description' => ['id' => '<p>Hotel di pusat kota.</p>'],
        'section_titles' => ['gallery' => ['id' => 'Foto pilihan']],
    ]);
    Slider::query()->create(['hotel_id' => $this->hotel->id, 'title' => ['id' => 'Selamat datang'], 'sort_order' => 1]);
    $category = GalleryCategory::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Lobi']);
    GalleryItem::query()->create(['hotel_id' => $this->hotel->id, 'gallery_category_id' => $category->id, 'title' => 'Lobi utama']);
    Facility::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Kolam renang', 'description' => 'Buka setiap hari']);
    roomFor($this->hotel);

    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        // Judul galeri diatur hotel; judul lain memakai bawaan.
        ->assertSee('Foto pilihan')->assertSee('Lobi utama')
        ->assertSee('Kamar favorit kami')->assertSee('Deluxe Double')
        ->assertSee('Layanan kami')->assertSee('Kolam renang')
        ->assertSee('Sekilas hotel kami')
        // Tag HTML dari teks lama dibuang, bukan ditampilkan atau dijalankan.
        ->assertSee('Hotel di pusat kota.')->assertDontSee('<p>Hotel di pusat kota.</p>', false)
        // Tidak ada event, jadi bagiannya tidak tampil.
        ->assertDontSee('Berita dan acara terbaru')
        ->assertSee('action="http://satu.dominicgroups.test/rooms"', false);
});

it('tetap tampil untuk hotel yang belum punya isi sama sekali', function (): void {
    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSee('Cari kamar')
        ->assertDontSee('Galeri foto')
        ->assertDontSee('Kamar favorit kami');
});

it('hanya menampilkan tiga kamar aktif pertama milik hotel itu sebagai kamar favorit', function (): void {
    $other = Hotel::factory()->withDomain('dua.dominicgroups.test')->create();

    roomFor($this->hotel, ['name' => 'Kamar A', 'sort_order' => 1]);
    roomFor($this->hotel, ['name' => 'Kamar B', 'sort_order' => 2]);
    roomFor($this->hotel, ['name' => 'Kamar C', 'sort_order' => 3]);
    roomFor($this->hotel, ['name' => 'Kamar D', 'sort_order' => 4]);
    roomFor($this->hotel, ['name' => 'Kamar Nonaktif', 'sort_order' => 0, 'is_active' => false]);
    roomFor($other, ['name' => 'Kamar Hotel Lain', 'sort_order' => 0]);

    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSeeInOrder(['Kamar A', 'Kamar B', 'Kamar C'])
        ->assertDontSee('Kamar D')
        ->assertDontSee('Kamar Nonaktif')
        ->assertDontSee('Kamar Hotel Lain');
});

it('menampilkan harga malam yang diminta dan mencoret harga normal bila lebih murah', function (): void {
    $room = roomFor($this->hotel);
    $tomorrow = today()->addDay()->toDateString();

    RoomRate::query()->create(['room_id' => $room->id, 'date' => today()->toDateString(), 'price' => 400_000, 'allotment' => 5]);
    RoomRate::query()->create(['room_id' => $room->id, 'date' => $tomorrow, 'price' => 255_000, 'allotment' => 5]);

    // Hari ini: harga sama dengan harga normal, jadi tidak ada yang dicoret.
    $this->get('http://satu.dominicgroups.test/rooms')
        ->assertOk()->assertSee('Rp400.000')->assertDontSee('<s>', false);

    $this->get('http://satu.dominicgroups.test/rooms?check_in='.$tomorrow)
        ->assertOk()->assertSee('Rp255.000')->assertSee('<s>Rp400.000</s>', false);
});

it('memakai harga bawaan bila malam itu belum punya harga, dan mengabaikan tanggal yang tidak sah', function (): void {
    roomFor($this->hotel);

    foreach (['', '?check_in=bukan-tanggal', '?check_in=2026-02-31', '?check_in=2020-01-01', '?check_in[]=x'] as $query) {
        $this->get('http://satu.dominicgroups.test/rooms'.$query)
            ->assertOk()
            ->assertSee('Rp400.000')
            ->assertViewHas('checkIn', fn ($date): bool => $date->isToday());
    }
});

it('tidak punya daftar kamar di situs grup', function (): void {
    $this->get('http://dominicgroups.test/rooms')->assertNotFound();
});
