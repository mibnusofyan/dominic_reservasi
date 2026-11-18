<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\RoomRate;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Http\Middleware\SetLocale;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->base = 'http://satu.dominicgroups.test';
    $this->checkIn = CarbonImmutable::today()->addDays(10);
});

/**
 * Harga malam berurutan mulai tanggal check-in.
 *
 * @param  list<int>  $prices
 */
function nightlyRates(Room $room, CarbonImmutable $checkIn, array $prices, int $allotment = 5): void
{
    foreach ($prices as $offset => $price) {
        RoomRate::query()->create(['room_id' => $room->id, 'date' => $checkIn->addDays($offset)->toDateString(), 'price' => $price, 'allotment' => $allotment]);
    }
}

/**
 * Parameter formulir cari.
 */
function stayQuery(CarbonImmutable $checkIn, int $nights = 2, int $guests = 2, int $rooms = 1, ?string $sort = null): string
{
    return '?'.http_build_query(array_filter(['check_in' => $checkIn->toDateString(), 'nights' => $nights, 'guests' => $guests, 'rooms' => $rooms, 'sort' => $sort]));
}

it('menampilkan ketersediaan dan total masa menginap di daftar kamar, tanpa perlu masuk', function (): void {
    $available = roomFor($this->hotel, ['name' => 'Kamar Tersedia', 'sort_order' => 3, 'base_price' => 400_000]);
    nightlyRates($available, $this->checkIn, [300_000, 350_000]);
    $soldOut = roomFor($this->hotel, ['name' => 'Kamar Habis', 'sort_order' => 1]);
    nightlyRates($soldOut, $this->checkIn, [300_000, 300_000], allotment: 0);
    $noRate = roomFor($this->hotel, ['name' => 'Kamar Tanpa Harga', 'sort_order' => 2]);
    nightlyRates($noRate, $this->checkIn, [300_000]);

    $response = $this->get($this->base.'/rooms'.stayQuery($this->checkIn))
        ->assertOk()
        ->assertViewIs('hotel.rooms.search')
        ->assertSee($this->checkIn->translatedFormat('j F Y').' sampai '.$this->checkIn->addDays(2)->translatedFormat('j F Y').' · 2 malam · 2 tamu · 1 kamar')
        ->assertSee('1 kamar tersedia.')
        // Kamar yang tersedia di atas, lalu yang lain dalam urutan hotel.
        ->assertSeeInOrder(['Kamar Tersedia', 'Rp650.000', 'Total 2 malam, 1 kamar', 'Kamar Habis', 'Habis untuk tanggal ini.',
            'Kamar Tanpa Harga', 'Belum bisa dipesan untuk tanggal ini.'])
        ->assertSee('<s>Rp800.000</s>', false)
        ->assertSee('href="'.e($this->base.'/rooms/'.$available->urlKey().'?check_in='.$this->checkIn->toDateString().'&nights=2&guests=2&rooms=1').'"', false)
        ->assertSee('href="'.e($this->base.'/search'.stayQuery($this->checkIn)).'"', false);

    // Formulir tetap berisi pencarian yang sedang dibuka.
    $response->assertSee('value="'.$this->checkIn->toDateString().'"', false)
        ->assertSee('<option value="2" selected>2</option>', false);
    $this->assertGuest('member');
});

it('mengurutkan kamar yang tersedia menurut harga', function (): void {
    foreach ([['Kamar Sedang', 300_000], ['Kamar Murah', 200_000], ['Kamar Mahal', 500_000]] as $index => [$name, $price]) {
        nightlyRates(roomFor($this->hotel, ['name' => $name, 'sort_order' => $index]), $this->checkIn, [$price]);
    }

    $this->get($this->base.'/rooms'.stayQuery($this->checkIn, nights: 1))
        ->assertSeeInOrder(['Kamar Sedang', 'Kamar Murah', 'Kamar Mahal'])
        ->assertSeeInOrder(['Urutkan:', 'Rekomendasi', 'Harga terendah', 'Harga tertinggi'])
        ->assertSee('href="'.e($this->base.'/rooms'.stayQuery($this->checkIn, nights: 1, sort: 'price_desc')).'"', false);

    $this->get($this->base.'/rooms'.stayQuery($this->checkIn, nights: 1, sort: 'price_asc'))
        ->assertSeeInOrder(['Kamar Murah', 'Kamar Sedang', 'Kamar Mahal'])
        // Urutan yang dipilih ikut terbawa saat pencarian diubah.
        ->assertSee('<input type="hidden" name="sort" value="price_asc">', false);

    $this->get($this->base.'/rooms'.stayQuery($this->checkIn, nights: 1, sort: 'price_desc'))
        ->assertSeeInOrder(['Kamar Mahal', 'Kamar Sedang', 'Kamar Murah']);
});

it('menyarankan jumlah kamar bila tamu melebihi kapasitas', function (): void {
    nightlyRates(roomFor($this->hotel, ['capacity' => 2]), $this->checkIn, [300_000]);

    $this->get($this->base.'/rooms'.stayQuery($this->checkIn, nights: 1, guests: 5))
        ->assertSee('Muat 2 tamu per kamar. Untuk 5 tamu, pilih paling sedikit 3 kamar.')
        ->assertSee('Tidak ada kamar yang tersedia untuk pencarian ini.');
});

it('membatasi isian pencarian yang tidak sah', function (): void {
    roomFor($this->hotel);

    $this->get($this->base.'/rooms?check_in=2020-01-01&nights=30&guests=abc&rooms=0')
        ->assertOk()
        ->assertViewHas('stay', fn (Stay $stay): bool => $stay->checkIn->isToday() && $stay->nights === 7 && $stay->guests === 2 && $stay->rooms === 1);

    $this->get($this->base.'/rooms?nights[]=2&rooms=9')
        ->assertViewHas('stay', fn (Stay $stay): bool => $stay->nights === 1 && $stay->rooms === 5);
});

it('tetap menampilkan katalog bila formulir cari belum dikirim', function (): void {
    roomFor($this->hotel);

    $this->get($this->base.'/rooms?check_in='.$this->checkIn->toDateString())
        ->assertViewIs('hotel.rooms.index')
        ->assertSee('Rp400.000');
});

it('menampilkan rincian harga masa menginap di detail kamar', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Deluxe Twin', 'capacity' => 2, 'base_price' => 400_000]);
    nightlyRates($room, $this->checkIn, [300_000, 350_000]);
    $other = roomFor($this->hotel, ['name' => 'Kamar Lain']);

    $this->get($this->base.'/rooms/'.$room->urlKey().stayQuery($this->checkIn, guests: 3, rooms: 2))
        ->assertOk()
        ->assertSeeInOrder(['<s>Rp1.600.000</s>', 'Rp1.300.000', 'Total 2 malam, 2 kamar', 'Harga per kamar per malam',
            $this->checkIn->translatedFormat('D, j M Y'), 'Rp300.000', $this->checkIn->addDay()->translatedFormat('D, j M Y'), 'Rp350.000',
            'Total untuk 2 kamar', 'Rp1.300.000'], false)
        ->assertSee('action="'.$this->base.'/rooms/'.$room->urlKey().'"', false)
        ->assertSee('Ketersediaan dan harga diperiksa ulang saat pemesanan.')
        // Kamar lain ditautkan dengan pencarian yang sama.
        ->assertSee('href="'.e($this->base.'/rooms/'.$other->urlKey().stayQuery($this->checkIn, guests: 3, rooms: 2)).'"', false);
});

it('menampilkan alasan di detail kamar bila kamar tidak bisa dipesan', function (): void {
    $room = roomFor($this->hotel);
    nightlyRates($room, $this->checkIn, [300_000, 300_000], allotment: 1);

    $this->get($this->base.'/rooms/'.$room->urlKey().stayQuery($this->checkIn, rooms: 2))
        ->assertSee('Habis untuk tanggal ini.')
        ->assertDontSee('Harga per kamar per malam');
});

it('membawa pencarian saat alamat kamar dialihkan', function (): void {
    $room = roomFor($this->hotel);

    $this->get($this->base.'/rooms/'.$room->id.stayQuery($this->checkIn, guests: 3, rooms: 2))
        ->assertStatus(301)
        ->assertRedirect($this->base.'/rooms/'.$room->urlKey().stayQuery($this->checkIn, guests: 3, rooms: 2));
});

it('mencari kamar di semua hotel dan menautkannya ke situs hotel masing-masing', function (): void {
    $two = Hotel::factory()->withDomain('dua.dominicgroups.test')->create(['name' => 'Hotel Dua']);
    $inactive = Hotel::factory()->inactive()->withDomain('tiga.dominicgroups.test')->create(['name' => 'Hotel Tutup']);
    $noDomain = Hotel::factory()->create(['name' => 'Hotel Tanpa Domain']);

    $first = roomFor($this->hotel, ['name' => 'Kamar Satu']);
    nightlyRates($first, $this->checkIn, [500_000, 500_000]);
    $second = roomFor($two, ['name' => 'Kamar Dua']);
    nightlyRates($second, $this->checkIn, [250_000, 250_000]);
    nightlyRates(roomFor($two, ['name' => 'Kamar Nonaktif', 'is_active' => false]), $this->checkIn, [100_000, 100_000]);
    nightlyRates(roomFor($inactive, ['name' => 'Kamar Hotel Tutup']), $this->checkIn, [100_000, 100_000]);
    nightlyRates(roomFor($noDomain, ['name' => 'Kamar Tanpa Domain']), $this->checkIn, [100_000, 100_000]);

    $this->get('http://dominicgroups.test/search'.stayQuery($this->checkIn, sort: 'price_asc'))
        ->assertOk()
        ->assertSee('2 kamar tersedia.')
        ->assertSeeInOrder(['Hotel Dua', 'Kamar Dua', 'Rp500.000', 'Hotel Satu', 'Kamar Satu', 'Rp1.000.000'])
        ->assertSee('href="'.e('http://dua.dominicgroups.test/rooms/'.$second->urlKey().stayQuery($this->checkIn)).'"', false)
        ->assertSee('href="'.e('http://satu.dominicgroups.test/rooms/'.$first->urlKey().stayQuery($this->checkIn)).'"', false)
        ->assertDontSee('Kamar Nonaktif')
        ->assertDontSee('Kamar Hotel Tutup')
        ->assertDontSee('Kamar Tanpa Domain');
});

it('menampilkan formulir cari semua hotel di beranda situs grup', function (): void {
    $this->get('http://dominicgroups.test/')
        ->assertOk()
        ->assertSee('<h1 class="section-title text-center">Cari kamar di semua hotel</h1>', false)
        ->assertSee('action="http://dominicgroups.test/search"', false);

    $this->get('http://dominicgroups.test/search')
        ->assertOk()
        ->assertSee('Pilih tanggal dan jumlah tamu untuk melihat kamar yang tersedia di semua hotel kami.')
        ->assertDontSee('kamar tersedia.');
});

it('menampilkan hasil pencarian dalam bahasa Inggris', function (): void {
    nightlyRates(roomFor($this->hotel, ['name' => 'Kamar Tersedia']), $this->checkIn, [300_000]);
    nightlyRates(roomFor($this->hotel, ['name' => 'Kamar Habis']), $this->checkIn, [300_000], allotment: 0);

    $this->withSession([SetLocale::SESSION_KEY => 'en'])
        ->get($this->base.'/rooms'.stayQuery($this->checkIn, nights: 1, guests: 1))
        ->assertSee('1 night · 1 guest · 1 room')
        ->assertSee('1 room available.')
        ->assertSee('Total for 1 night, 1 room')
        ->assertSee('Sold out for these dates.');
});

it('tidak mengubah harga dan daftar kamar saat hotel punya ulasan yang tampil (TL-08)', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Kamar Berulasan']);
    nightlyRates($room, $this->checkIn, [300_000, 350_000]);
    // Pencarian sistem lama menggabungkan tabel ulasan, sehingga harga kamar yang punya dua ulasan aktif ikut berlipat.
    // Ulasan kini per hotel dan dihitung terpisah dari harga.
    foreach ([5, 4] as $offset => $rating) {
        $past = bookNights($room, [today()->subDays(40 + $offset)->toDateString()], 1, BookingStatus::Paid);
        Review::query()->create([
            'booking_id' => $past->id, 'member_id' => $past->member_id, 'hotel_id' => $this->hotel->id,
            'rating' => $rating, 'status' => ReviewStatus::Published, 'published_at' => now(),
        ]);
    }
    $sameStay = fn ($results): bool => $results->count() === 1 && $results->first()->roomSubtotal() === 650_000;

    $this->get($this->base.'/rooms'.stayQuery($this->checkIn))
        ->assertOk()
        ->assertViewHas('results', $sameStay)
        ->assertSee('Rp650.000');
    $this->get('http://dominicgroups.test/search'.stayQuery($this->checkIn))
        ->assertOk()
        ->assertViewHas('results', $sameStay);
});
