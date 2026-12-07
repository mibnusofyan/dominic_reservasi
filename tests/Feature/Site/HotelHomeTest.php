<?php

declare(strict_types=1);

use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Hotel\Slider;
use App\Domain\Inventory\RoomRate;
use Illuminate\Support\Facades\Storage;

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

it('tetap tampil untuk hotel yang belum punya isi sama sekali, dengan nama hotel di hero', function (): void {
    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSee('sm:text-5xl">Hotel Satu</p>', false)
        ->assertSee('Cari kamar')
        ->assertDontSee('Galeri foto')
        ->assertDontSee('Kamar favorit kami');
});

it('menampilkan slider yang gambarnya hilang di atas foto hotel dari situs grup', function (): void {
    Storage::fake('public');
    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true);
    $this->hotel->addMediaFromString($png)->usingFileName('depan-hotel.png')->toMediaCollection('landing');
    Slider::query()->create(['hotel_id' => $this->hotel->id, 'title' => ['id' => 'Pesan kamar sekarang'], 'sort_order' => 1]);

    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSeeInOrder(['data-slide', 'depan-hotel', 'Pesan kamar sekarang'], false)
        ->assertSee('<meta property="og:image" content="http://satu.dominicgroups.test/storage/', false);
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

it('menyebut harga bawaan sebagai harga normal pada malam yang tidak dijual atau belum diatur', function (): void {
    $notForSale = roomFor($this->hotel, ['name' => 'Kamar Tidak Dijual', 'base_price' => 295_000, 'sort_order' => 1]);
    roomFor($this->hotel, ['name' => 'Kamar Belum Diatur', 'base_price' => 310_000, 'sort_order' => 2]);
    $priced = roomFor($this->hotel, ['name' => 'Kamar Berharga', 'base_price' => 400_000, 'sort_order' => 3]);
    $night = today()->addDay();

    RoomRate::query()->create(['room_id' => $notForSale->id, 'date' => $night->toDateString(), 'price' => 0, 'allotment' => 0]);
    RoomRate::query()->create(['room_id' => $priced->id, 'date' => $night->toDateString(), 'price' => 350_000, 'allotment' => 5]);

    $notBookable = 'Belum bisa dipesan untuk malam '.$night->translatedFormat('j M').'.';
    $response = $this->get('http://satu.dominicgroups.test/rooms?check_in='.$night->toDateString())
        ->assertOk()
        ->assertSeeInOrder(['Kamar Tidak Dijual', 'Harga normal', 'Rp295.000', 'per malam', $notBookable,
            'Kamar Belum Diatur', 'Harga normal', 'Rp310.000', 'per malam', $notBookable,
            'Kamar Berharga', 'Rp400.000', 'Rp350.000', 'per malam']);
    // Kamar yang berharga malam itu tidak diberi keterangan "belum bisa dipesan".
    expect(substr_count((string) $response->getContent(), $notBookable))->toBe(2);

    // Kartu di beranda memakai malam ini.
    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSeeInOrder(['Kamar Tidak Dijual', 'Harga normal', 'Rp295.000', 'per malam', 'Belum bisa dipesan untuk malam '.today()->translatedFormat('j M').'.']);

    $this->withSession(['locale' => 'en'])->get('http://satu.dominicgroups.test/rooms?check_in='.$night->toDateString())
        ->assertOk()
        ->assertSeeInOrder(['Kamar Belum Diatur', 'Regular price', 'Rp310.000', 'per night', 'Not bookable for the night of '.$night->locale('en')->translatedFormat('j M').' yet.']);
});

it('tidak punya daftar kamar di situs grup', function (): void {
    $this->get('http://dominicgroups.test/rooms')->assertNotFound();
});
