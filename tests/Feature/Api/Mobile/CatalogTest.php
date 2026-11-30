<?php

declare(strict_types=1);

use App\Domain\Catalog\Event;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Inventory\RoomRate;
use App\Domain\Member\Member;
use App\Domain\Member\ReviewStatus;
use App\Http\Api\Mobile\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/*
 * Katalog API mobile (docs/mobile/KONTRAK-API.md §3): hotel, kamar, galeri, ulasan, paket, promo, dan acara. Isinya harus
 * sama dengan yang ditampilkan situs: hotel aktif dalam cakupan (M-03), urutan halaman situs, teks biasa, dan gambar
 * beralamat absolut.
 */

beforeEach(function (): void {
    $this->withHeader('Accept-Language', 'id');
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu']);
});

it('menampilkan hotel aktif urut id dengan ringkasan ulasan yang tampil dan harga termurah malam ini', function (): void {
    $withRate = roomFor($this->hotel, ['base_price' => 400_000]);
    ratesFrom($withRate, CarbonImmutable::today(), [350_000]);
    // Tanpa tarif malam ini katalog memakai harga normal, seperti daftar kamar situs; tarif 0 berarti belum diatur.
    $withoutRate = roomFor($this->hotel, ['base_price' => 300_000]);
    ratesFrom($withoutRate, CarbonImmutable::today(), [0]);
    roomFor($this->hotel, ['base_price' => 100_000, 'is_active' => false]);
    foreach ([[5, ReviewStatus::Published], [4, ReviewStatus::Published], [1, ReviewStatus::Pending], [2, ReviewStatus::Hidden]] as [$rating, $status]) {
        reviewFor($withRate, $rating, $status);
    }
    $empty = Hotel::factory()->create(['name' => 'Hotel Tanpa Kamar']);
    Hotel::factory()->inactive()->create();
    Hotel::factory()->create()->delete();

    $this->getJson('/api/mobile/v1/hotels')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $this->hotel->id)
        ->assertJsonPath('data.0.code', $this->hotel->code)
        ->assertJsonPath('data.0.rating', ['average' => 4.5, 'count' => 2])
        ->assertJsonPath('data.0.price_from', 300_000)
        ->assertJsonPath('data.1.id', $empty->id)
        ->assertJsonPath('data.1.rating', ['average' => null, 'count' => 0])
        ->assertJsonPath('data.1.price_from', null)
        ->assertJsonPath('data.1.logo', null)
        ->assertJsonPath('meta', []);
});

it('membatasi hotel lewat MOBILE_HOTELS dan memperlakukan hotel lain seperti tidak ada', function (): void {
    config(['mobile.hotels' => [$this->hotel->code]]);
    $room = roomFor($this->hotel);
    $other = Hotel::factory()->create();
    $otherRoom = roomFor($other);
    $package = Package::query()->create(['hotel_id' => $other->id, 'name' => 'Paket Lain']);
    $promo = Promo::query()->create(['hotel_id' => $other->id, 'name' => 'Promo Lain']);
    $event = Event::query()->create(['hotel_id' => $other->id, 'title' => 'Acara Lain']);
    $inactive = Hotel::factory()->inactive()->create();
    $stay = 'check_in='.CarbonImmutable::today()->addDay()->toDateString().'&check_out='.CarbonImmutable::today()->addDays(2)->toDateString();

    $this->getJson('/api/mobile/v1/hotels')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->hotel->id);
    $this->getJson('/api/mobile/v1/rooms')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $room->id);

    foreach ([$other, $inactive] as $hidden) {
        foreach (['', '/gallery', '/reviews', '/extrabed?'.$stay] as $suffix) {
            $this->getJson('/api/mobile/v1/hotels/'.$hidden->id.$suffix)->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
        }
        foreach (['rooms', 'packages', 'promos', 'events'] as $list) {
            $this->getJson('/api/mobile/v1/'.$list.'?hotel_id='.$hidden->id)
                ->assertUnprocessable()
                ->assertJsonPath('error.fields.hotel_id', ['Hotel yang dipilih tidak tersedia.']);
        }
        $this->getJson('/api/mobile/v1/availability?hotel_id='.$hidden->id.'&'.$stay.'&rooms=1&guests=1')
            ->assertUnprocessable()
            ->assertJsonPath('error.fields.hotel_id', ['Hotel yang dipilih tidak tersedia.']);
    }

    foreach (['rooms/'.$otherRoom->id, 'packages/'.$package->id, 'promos/'.$promo->id, 'events/'.$event->id] as $path) {
        $this->getJson('/api/mobile/v1/'.$path)->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }
});

it('memberi detail hotel dalam bahasa permintaan, sebagai teks biasa, dengan kontak yang juga tampil di situs', function (): void {
    $hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'address' => '<p>Jl. Merdeka No. 1</p>',
        'email' => 'info@satu.test',
        'reservation_email' => 'reservasi-internal@satu.test',
        'phone' => ' (0281) 123456 ',
        'mobile_phone' => '0812 3456 7890',
        'staff_whatsapp_number' => '081299998888',
        'maps_url' => 'javascript:alert(1)',
        'social_links' => [
            'facebook' => ['url' => 'https://facebook.com/satu', 'label' => ''],
            'twitter' => ['url' => 'twitter.com/satu', 'label' => 'Satu'],
            'instagram' => ['url' => 'https://instagram.com/satu', 'label' => '@satu'],
        ],
        'offers_pickup' => true,
    ]);
    HotelContent::query()->create([
        'hotel_id' => $hotel->id,
        'overview_title' => ['id' => 'Tentang Kami', 'en' => 'About Us'],
        'overview_description' => ['id' => "<p>Baris satu.\r\nBaris dua.</p><p>Paragraf <b>dua</b>.</p>"],
    ]);
    Facility::query()->create(['hotel_id' => $hotel->id, 'name' => 'Restoran', 'description' => '<p>Buka <i>24 jam</i></p>', 'sort_order' => 2]);
    Facility::query()->create(['hotel_id' => $hotel->id, 'name' => 'Kolam Renang', 'sort_order' => 1]);
    roomFor($hotel);
    roomFor($hotel, ['is_active' => false]);

    $response = $this->getJson('http://localhost/api/mobile/v1/hotels/'.$hotel->id)
        ->assertOk()
        ->assertJsonPath('data.address', 'Jl. Merdeka No. 1')
        ->assertJsonPath('data.description_title', 'Tentang Kami')
        ->assertJsonPath('data.description', "Baris satu.\nBaris dua.\n\nParagraf dua.")
        ->assertJsonPath('data.images', [])
        ->assertJsonPath('data.facilities.0.name', 'Kolam Renang')
        ->assertJsonPath('data.facilities.0.description', null)
        ->assertJsonPath('data.facilities.1.description', 'Buka 24 jam')
        ->assertJsonPath('data.contact', [
            'phone' => '(0281) 123456',
            'mobile' => '0812 3456 7890',
            'whatsapp_url' => 'https://wa.me/6281234567890',
            'email' => 'info@satu.test',
            'maps_url' => null,
            'website_url' => 'http://satu.dominicgroups.test',
        ])
        ->assertJsonPath('data.social_links', [
            ['network' => 'facebook', 'url' => 'https://facebook.com/satu', 'label' => null],
            ['network' => 'instagram', 'url' => 'https://instagram.com/satu', 'label' => '@satu'],
        ])
        ->assertJsonPath('data.offers_pickup', true)
        ->assertJsonPath('data.rooms_count', 1);

    // Alamat dan nomor internal staf tidak pernah dikirim.
    expect($response->getContent())->not->toContain('reservasi-internal')->not->toContain('99998888');

    // Bahasa Inggris memakai terjemahannya; teks yang hanya ada dalam bahasa Indonesia tetap dikirim.
    $this->getJson('/api/mobile/v1/hotels/'.$hotel->id, ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertHeader('Content-Language', 'en')
        ->assertJsonPath('data.description_title', 'About Us')
        ->assertJsonPath('data.description', "Baris satu.\nBaris dua.\n\nParagraf dua.");
});

it('mengirim gambar sebagai alamat absolut ukuran kecil dan besar', function (): void {
    $this->hotel->addMedia(UploadedFile::fake()->image('logo.png', 60, 40))->toMediaCollection(Hotel::LOGO);
    $room = roomFor($this->hotel);
    $room->addMedia(UploadedFile::fake()->image('kamar-satu.jpg', 60, 40))->toMediaCollection('images');
    $room->addMedia(UploadedFile::fake()->image('kamar-dua.jpg', 60, 40))->toMediaCollection('images');

    $logo = $this->getJson('/api/mobile/v1/hotels')->assertOk()->json('data.0.logo');
    expect($logo['thumb'])->toStartWith('https://example.test/storage/')->toEndWith('/conversions/logo-thumb.webp')
        ->and($logo['large'])->toEndWith('/conversions/logo-large.webp');

    $detail = $this->getJson('/api/mobile/v1/rooms/'.$room->id)->assertOk();
    expect($detail->json('data.images'))->toHaveCount(2)
        ->and($detail->json('data.images.1.thumb'))->toEndWith('/conversions/kamar-dua-thumb.webp')
        // Sampul kamar adalah foto pertamanya.
        ->and($detail->json('data.image'))->toBe($detail->json('data.images.0'));
});

it('menampilkan katalog kamar seperti daftar kamar situs: kamar aktif, urutan hotel, dan harga malam ini', function (): void {
    $second = roomFor($this->hotel, ['name' => 'Suite', 'sort_order' => 2, 'base_price' => 900_000]);
    $first = roomFor($this->hotel, ['name' => 'Standard', 'sort_order' => 1, 'base_price' => 300_000, 'description' => '<p>Luas 20 m²</p>']);
    ratesFrom($first, CarbonImmutable::today(), [275_000]);
    // Tarif hari lain tidak dipakai katalog.
    ratesFrom($second, CarbonImmutable::today()->addDay(), [500_000]);
    roomFor($this->hotel, ['name' => 'Nonaktif', 'is_active' => false]);
    roomFor($this->hotel, ['name' => 'Dihapus'])->delete();
    $otherHotel = Hotel::factory()->create();
    $otherRoom = roomFor($otherHotel, ['name' => 'Kamar Hotel Dua', 'sort_order' => 0]);

    $this->getJson('/api/mobile/v1/rooms?hotel_id='.$this->hotel->id)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Standard')
        ->assertJsonPath('data.0.nightly_price', 275_000)
        ->assertJsonPath('data.0.hotel', ['id' => $this->hotel->id, 'name' => 'Hotel Satu'])
        ->assertJsonPath('data.0.type', 'Deluxe')
        ->assertJsonPath('data.0.bed_type', 'double')
        ->assertJsonPath('data.1.name', 'Suite')
        ->assertJsonPath('data.1.nightly_price', 900_000);

    // Tanpa hotel_id: semua hotel dalam cakupan, urut hotel lalu urutan kamar.
    expect($this->getJson('/api/mobile/v1/rooms')->assertOk()->json('data.*.id'))->toBe([$first->id, $second->id, $otherRoom->id]);

    $this->getJson('/api/mobile/v1/rooms/'.$first->id)
        ->assertOk()
        ->assertJsonPath('data.description', 'Luas 20 m²')
        ->assertJsonPath('data.images', [])
        ->assertJsonPath('data.image', null);

    $inactive = roomFor($this->hotel, ['is_active' => false]);
    foreach ([$inactive->id, 999_999, 'abc', '0', '01'] as $id) {
        $this->getJson('/api/mobile/v1/rooms/'.$id)->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }
});

it('menampilkan paket dan promo dengan urutan situs, ringkasan, dan deskripsi teks biasa', function (): void {
    $long = '<p>'.str_repeat('Menginap dua malam dengan sarapan. ', 6).'</p>';
    $second = Package::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Paket B', 'description' => $long, 'sort_order' => 2]);
    $first = Package::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Paket A', 'sort_order' => 1]);
    $promo = Promo::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Promo Sabtu', 'description' => "Potongan\r\n10%", 'sort_order' => 1]);

    $packages = $this->getJson('/api/mobile/v1/packages?hotel_id='.$this->hotel->id)->assertOk();
    expect($packages->json('data.*.id'))->toBe([$first->id, $second->id])
        ->and($packages->json('data.0.summary'))->toBeNull()
        ->and($packages->json('data.1.summary'))->toStartWith('Menginap dua malam dengan sarapan. Menginap')->toEndWith('...')
        ->and(mb_strlen($packages->json('data.1.summary')))->toBeLessThanOrEqual(Text::SUMMARY_LENGTH + 3)
        ->and($packages->json('data.1.description'))->toBe(trim(str_repeat('Menginap dua malam dengan sarapan. ', 6)));

    $this->getJson('/api/mobile/v1/promos/'.$promo->id)
        ->assertOk()
        ->assertJsonPath('data.name', 'Promo Sabtu')
        ->assertJsonPath('data.description', "Potongan\n10%")
        ->assertJsonPath('data.hotel.id', $this->hotel->id);

    // Paket dan promo tabelnya terpisah: id paket bukan id promo.
    $this->getJson('/api/mobile/v1/promos/'.$first->id)->assertNotFound();
    $this->getJson('/api/mobile/v1/packages/'.$first->id)->assertOk()->assertJsonPath('data.name', 'Paket A');
});

it('menampilkan acara seperti halaman acara situs: yang terbaru lebih dulu, tanpa tanggal di akhir, termasuk yang sudah lewat', function (): void {
    $past = Event::query()->create(['hotel_id' => $this->hotel->id, 'title' => 'Sudah Lewat', 'starts_on' => '2025-01-01', 'ends_on' => '2025-01-02']);
    $undated = Event::query()->create(['hotel_id' => $this->hotel->id, 'title' => 'Tanpa Tanggal']);
    $upcoming = Event::query()->create(['hotel_id' => $this->hotel->id, 'title' => 'Akan Datang', 'content' => '<p>Isi <b>acara</b></p>', 'starts_on' => CarbonImmutable::today()->addWeek()->toDateString()]);

    $events = $this->getJson('/api/mobile/v1/events')->assertOk();
    expect($events->json('data.*.id'))->toBe([$upcoming->id, $past->id, $undated->id])
        ->and($events->json('data.0.description'))->toBe('Isi acara')
        ->and($events->json('data.0.ends_on'))->toBeNull()
        ->and($events->json('data.2.starts_on'))->toBeNull();

    $this->getJson('/api/mobile/v1/events/'.$past->id)
        ->assertOk()
        ->assertJsonPath('data.starts_on', '2025-01-01')
        ->assertJsonPath('data.ends_on', '2025-01-02');
});

it('menyusun galeri seperti halaman galeri situs', function (): void {
    $rooms = galleryCategory($this->hotel, 'Kamar', 2);
    $lobby = galleryCategory($this->hotel, 'Lobi', 1);
    $deluxe = galleryCategory($this->hotel, 'Deluxe', 2, $rooms);
    $suite = galleryCategory($this->hotel, 'Suite', 1, $rooms);
    galleryCategory($this->hotel, 'Kosong', 3);
    $noImage = galleryCategory($this->hotel, 'Tanpa Gambar', 4);
    galleryPhoto($noImage, 'Foto Hilang', 1, image: false);

    $deluxePhoto = galleryPhoto($deluxe, 'Deluxe Satu', 1);
    $suitePhoto = galleryPhoto($suite, 'Suite Satu', 1);
    $ownSecond = galleryPhoto($rooms, 'Lorong Dua', 2);
    $ownFirst = galleryPhoto($rooms, 'Lorong Satu', 1);
    $lobbyPhoto = galleryPhoto($lobby, 'Lobi Satu', 1);

    $gallery = $this->getJson('/api/mobile/v1/hotels/'.$this->hotel->id.'/gallery')->assertOk();

    // Kategori utama tanpa foto (atau tanpa gambar) tidak dikirim. Di dalam kategori: foto miliknya, lalu foto per
    // subkategori menurut urutan subkategori.
    expect($gallery->json('data.*.name'))->toBe(['Lobi', 'Kamar'])
        ->and($gallery->json('data.0.photos.*.id'))->toBe([$lobbyPhoto->id])
        ->and($gallery->json('data.1.photos.*.id'))->toBe([$ownFirst->id, $ownSecond->id, $suitePhoto->id, $deluxePhoto->id])
        ->and($gallery->json('data.1.photos.*.subcategory'))->toBe([null, null, 'Suite', 'Deluxe'])
        ->and($gallery->json('data.1.photos.2.image.large'))->toStartWith('https://example.test/storage/');
});

it('menampilkan ulasan yang tampil, terbaru lebih dulu, berhalaman, dengan nama depan dan inisial tamu', function (): void {
    $room = roomFor($this->hotel);
    $oldest = reviewFor($room, 4, ReviewStatus::Published, ['comment' => "  Nyaman.\r\nAkan kembali.  "], Member::factory()->create(['first_name' => 'Budi', 'last_name' => 'Santoso Wibowo']));
    reviewFor($room, 1, ReviewStatus::Pending);
    reviewFor($room, 2, ReviewStatus::Hidden);
    $middle = reviewFor($room, 5, ReviewStatus::Published, [
        'reply' => 'Terima kasih!',
        'replied_at' => '2026-11-20 08:30:00',
    ], Member::factory()->create(['first_name' => null, 'last_name' => null]));
    $newest = reviewFor($room, 3, ReviewStatus::Published, member: Member::factory()->create(['first_name' => 'Ani', 'last_name' => null]));

    $first = $this->getJson('/api/mobile/v1/hotels/'.$this->hotel->id.'/reviews?per_page=2')->assertOk();
    expect($first->json('data.*.id'))->toBe([$newest->id, $middle->id])
        ->and($first->json('data.0.reviewer_name'))->toBe('Ani')
        ->and($first->json('data.0.reply'))->toBeNull()
        ->and($first->json('data.0.replied_at'))->toBeNull()
        ->and($first->json('data.1.reviewer_name'))->toBe('Tamu')
        ->and($first->json('data.1.reply'))->toBe('Terima kasih!')
        ->and($first->json('data.1.replied_at'))->toBe('2026-11-20T08:30:00+07:00')
        ->and($first->json('data.1.stay_month'))->toBe(CarbonImmutable::today()->subDays(11)->format('Y-m'))
        ->and($first->json('meta'))->toBe([
            'page' => 1,
            'per_page' => 2,
            'total' => 3,
            'last_page' => 2,
            'rating' => ['average' => 4.0, 'count' => 3],
        ]);

    $this->getJson('/api/mobile/v1/hotels/'.$this->hotel->id.'/reviews?per_page=2&page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $oldest->id)
        ->assertJsonPath('data.0.reviewer_name', 'Budi W.')
        ->assertJsonPath('data.0.comment', "Nyaman.\nAkan kembali.");

    // Nama tamu tanpa nama mengikuti bahasa permintaan.
    $this->getJson('/api/mobile/v1/hotels/'.$this->hotel->id.'/reviews', ['Accept-Language' => 'en'])
        ->assertJsonPath('data.1.reviewer_name', 'Guest');

    $this->getJson('/api/mobile/v1/hotels/'.$this->hotel->id.'/reviews?per_page=51&page=0')
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.per_page', ['Jumlah per halaman harus antara 1 dan 50.'])
        ->assertJsonPath('error.fields.page', ['Halaman paling kecil 1.']);
});

it('menjawab daftar kosong sebagai array kosong', function (): void {
    foreach (['rooms', 'packages', 'promos', 'events', 'hotels/'.$this->hotel->id.'/gallery', 'hotels/'.$this->hotel->id.'/reviews'] as $path) {
        $response = $this->getJson('/api/mobile/v1/'.$path)->assertOk()->assertJsonPath('data', []);
        expect($response->getContent())->toContain('"data":[]');
    }
});

it('memperbarui harga malam ini saat tarif berubah', function (): void {
    $room = roomFor($this->hotel, ['base_price' => 400_000]);
    $this->getJson('/api/mobile/v1/rooms/'.$room->id)->assertJsonPath('data.nightly_price', 400_000);

    RoomRate::query()->create(['room_id' => $room->id, 'date' => CarbonImmutable::today()->toDateString(), 'price' => 380_000, 'allotment' => 2]);

    $this->getJson('/api/mobile/v1/rooms/'.$room->id)->assertJsonPath('data.nightly_price', 380_000);
    $this->getJson('/api/mobile/v1/hotels/'.$this->hotel->id)->assertJsonPath('data.price_from', 380_000);
});
