<?php

declare(strict_types=1);

use App\Domain\Catalog\BedType;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\RoomRate;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
});

it('menampilkan rincian, keterangan, dan harga kamar', function (): void {
    $room = roomFor($this->hotel, [
        'name' => 'Deluxe Twin',
        'bed_type' => BedType::Twin,
        'includes_breakfast' => false,
        'has_wifi' => true,
        'is_smoking' => true,
        'allows_extrabed' => true,
        'capacity' => 3,
        'description' => '<p>Luas : 24 m2</p><p>Pemandangan kota &amp; kolam</p><script>alert(1)</script>',
    ]);

    $this->get('http://satu.dominicgroups.test/rooms/'.$room->urlKey())
        ->assertOk()
        ->assertSee('<title>Deluxe Twin — Hotel Satu</title>', false)
        ->assertSeeInOrder(['Kapasitas', '3 tamu', 'Tempat tidur', 'Tempat tidur twin', 'Sarapan', 'Tidak termasuk',
            'Wi-Fi', 'Tersedia', 'Merokok', 'Kamar merokok', 'Extrabed', 'Bisa ditambah'])
        // HTML dari editor lama tampil sebagai teks; skrip tidak ikut tampil maupun berjalan.
        ->assertSee("Luas : 24 m2\n\nPemandangan kota &amp; kolam", false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('Rp400.000');
});

it('memakai alamat dengan slug dan mengalihkan alamat lama ke alamat yang benar', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Studio 1 Bed Besar ( Room Only )']);

    expect($room->urlKey())->toBe($room->id.'-studio-1-bed-besar-room-only');

    $this->get('http://satu.dominicgroups.test/rooms/'.$room->id)
        ->assertRedirect('http://satu.dominicgroups.test/rooms/'.$room->urlKey())
        ->assertStatus(301);

    $tomorrow = today()->addDay()->toDateString();

    // Tanggal check-in ikut dibawa saat dialihkan.
    $this->get('http://satu.dominicgroups.test/rooms/'.$room->id.'-nama-lama?check_in='.$tomorrow)
        ->assertRedirect('http://satu.dominicgroups.test/rooms/'.$room->urlKey().'?check_in='.$tomorrow);
});

it('menampilkan harga malam yang dipilih', function (): void {
    $room = roomFor($this->hotel);
    $tomorrow = today()->addDay();

    RoomRate::query()->create(['room_id' => $room->id, 'date' => $tomorrow->toDateString(), 'price' => 255_000, 'allotment' => 5]);

    $this->get('http://satu.dominicgroups.test/rooms/'.$room->urlKey().'?check_in='.$tomorrow->toDateString())
        ->assertOk()
        ->assertSee('<s>Rp400.000</s>', false)
        ->assertSee('Rp255.000')
        ->assertSee('value="'.$tomorrow->toDateString().'"', false);
});

it('tidak menampilkan harga normal seolah harga malam yang tidak dijual atau belum diatur', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Deluxe Twin', 'base_price' => 295_000]);
    $notForSale = today()->addDay();
    $notSet = today()->addDays(2);
    RoomRate::query()->create(['room_id' => $room->id, 'date' => $notForSale->toDateString(), 'price' => 0, 'allotment' => 0]);

    foreach ([$notForSale, $notSet] as $night) {
        $this->get('http://satu.dominicgroups.test/rooms/'.$room->urlKey().'?check_in='.$night->toDateString())
            ->assertOk()
            ->assertDontSee('Harga untuk malam')
            ->assertSeeInOrder(['Harga normal', 'Rp295.000', 'per malam', 'Belum bisa dipesan untuk malam '.$night->translatedFormat('j F Y').'.'])
            // Bilah pemesanan di layar kecil juga menyebutnya harga normal.
            ->assertSee('Harga normal per malam');
    }

    $this->withSession(['locale' => 'en'])->get('http://satu.dominicgroups.test/rooms/'.$room->urlKey().'?check_in='.$notSet->toDateString())
        ->assertOk()
        ->assertDontSee('Price for the night of')
        ->assertSeeInOrder(['Regular price', 'Rp295.000', 'per night', 'Not bookable for the night of '.$notSet->locale('en')->translatedFormat('j F Y').' yet.'])
        ->assertSee('Regular price per night');
});

it('tetap menyebut harga malam yang dipilih bila malam itu berharga', function (): void {
    $room = roomFor($this->hotel, ['base_price' => 295_000]);
    $night = today()->addDay();
    RoomRate::query()->create(['room_id' => $room->id, 'date' => $night->toDateString(), 'price' => 295_000, 'allotment' => 0]);

    // Jatah habis tetap berharga: katalog menampilkan harganya, ketersediaan diperiksa saat pemesanan.
    $this->get('http://satu.dominicgroups.test/rooms/'.$room->urlKey().'?check_in='.$night->toDateString())
        ->assertOk()
        ->assertSee('Harga untuk malam '.$night->translatedFormat('j F Y').'.')
        ->assertDontSee('Belum bisa dipesan')
        ->assertDontSee('Harga normal per malam');
});

it('menjawab 404 untuk kamar hotel lain, kamar nonaktif, dan kamar yang dihapus', function (): void {
    $other = Hotel::factory()->withDomain('dua.dominicgroups.test')->create();
    $foreign = roomFor($other, ['name' => 'Kamar Hotel Lain']);
    $inactive = roomFor($this->hotel, ['name' => 'Kamar Nonaktif', 'is_active' => false]);
    $deleted = roomFor($this->hotel, ['name' => 'Kamar Dihapus']);
    $deleted->delete();

    foreach ([$foreign, $inactive, $deleted] as $room) {
        $this->get('http://satu.dominicgroups.test/rooms/'.$room->urlKey())->assertNotFound();
    }

    $this->get('http://satu.dominicgroups.test/rooms/99999')->assertNotFound();
    $this->get('http://dominicgroups.test/rooms/'.$foreign->urlKey())->assertNotFound();
});

it('menampilkan kamar lain dari hotel yang sama, tanpa kamar ini', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Kamar Utama', 'sort_order' => 1]);
    roomFor($this->hotel, ['name' => 'Kamar Dua', 'sort_order' => 2]);
    roomFor(Hotel::factory()->create(), ['name' => 'Kamar Hotel Lain']);

    $response = $this->get('http://satu.dominicgroups.test/rooms/'.$room->urlKey())->assertOk();

    $response->assertSee('Kamar lain')->assertSee('Kamar Dua')->assertDontSee('Kamar Hotel Lain');
    expect(substr_count((string) $response->getContent(), 'Kamar Utama'))->toBeGreaterThan(0);
    $response->assertViewHas('otherRooms', fn ($rooms): bool => $rooms->pluck('name')->all() === ['Kamar Dua']);
});

it('menautkan kartu kamar ke detailnya, dengan tanggal check-in yang dipilih', function (): void {
    $room = roomFor($this->hotel);
    $tomorrow = today()->addDay()->toDateString();

    $this->get('http://satu.dominicgroups.test/rooms?check_in='.$tomorrow)
        ->assertSee('href="http://satu.dominicgroups.test/rooms/'.$room->urlKey().'?check_in='.$tomorrow.'"', false);

    $this->get('http://satu.dominicgroups.test/')
        ->assertSee('href="http://satu.dominicgroups.test/rooms/'.$room->urlKey().'"', false);
});

it('menampilkan foto kamar yang bisa dibuka di lightbox', function (): void {
    Storage::fake('public');
    $room = roomFor($this->hotel);
    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true);

    $room->addMediaFromString($png)->usingFileName('kamar.png')->toMediaCollection('images');
    $room->addMediaFromString($png)->usingFileName('kamar-2.png')->toMediaCollection('images');

    $this->get('http://satu.dominicgroups.test/rooms/'.$room->urlKey())
        ->assertOk()
        ->assertSee('data-lightbox="room"', false)
        ->assertSee('Foto Deluxe Double, nomor 2');
});
