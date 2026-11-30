<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Inventory\RoomAvailability;
use Carbon\CarbonImmutable;

/*
 * GET /availability dan GET /hotels/{id}/extrabed (KONTRAK-API.md §3.5, §3.8). Batas masa menginap sama dengan checkout
 * situs, dan status serta harganya sama dengan pencarian kamar situs (RM2). Kasus batas di sini adalah kasus uji black-box
 * Inkremen 1 (RENCANA-PENGEMBANGAN.md §5): malam 0/1/7/8, kamar 0/1/5/6, tamu melebihi kapasitas, check-in kemarin,
 * hotel nonaktif, kamar tanpa tarif, dan jatah habis.
 */

beforeEach(function (): void {
    $this->withHeader('Accept-Language', 'id');
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->checkIn = CarbonImmutable::today()->addDays(10);

    // Alamat pencarian: dua malam mulai $this->checkIn, satu kamar, dua tamu, di hotel ini; isian lain menimpa.
    $this->search = fn (array $query = []): string => '/api/mobile/v1/availability?'.http_build_query($query + [
        'hotel_id' => $this->hotel->id,
        'check_in' => $this->checkIn->toDateString(),
        'check_out' => $this->checkIn->addDays(2)->toDateString(),
        'rooms' => 1,
        'guests' => 2,
    ]);
});

it('menerapkan batas masa menginap, kamar, dan tamu yang sama dengan checkout situs', function (int $checkIn, int $nights, mixed $rooms, int $guests, array $query, ?string $field, ?string $message): void {
    $room = roomFor($this->hotel, ['capacity' => 2]);
    ratesFrom($room, CarbonImmutable::today(), array_fill(0, 30, 300_000));
    $start = CarbonImmutable::today()->addDays($checkIn);

    $response = $this->getJson(($this->search)($query + [
        'check_in' => $start->toDateString(),
        'check_out' => $start->addDays($nights)->toDateString(),
        'rooms' => $rooms,
        'guests' => $guests,
    ]));

    if ($field === null) {
        $response->assertOk()
            ->assertJsonPath('meta.nights', $nights)
            ->assertJsonPath('meta.rooms', $rooms)
            ->assertJsonPath('data.0.status', 'available');
    } else {
        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.fields.'.$field, [$message]);
    }
})->with([
    'malam 0' => [10, 0, 1, 2, [], 'check_out', 'Tanggal check-out harus setelah tanggal check-in.'],
    'malam 1' => [10, 1, 1, 2, [], null, null],
    'malam 7' => [10, 7, 1, 2, [], null, null],
    'malam 8' => [10, 8, 1, 2, [], 'check_out', 'Lama menginap paling lama 7 malam.'],
    'kamar 0' => [10, 2, 0, 2, [], 'rooms', 'Jumlah kamar harus antara 1 dan 5.'],
    'kamar 1' => [10, 2, 1, 2, [], null, null],
    'kamar 5' => [10, 2, 5, 10, [], null, null],
    'kamar 6' => [10, 2, 6, 10, [], 'rooms', 'Jumlah kamar harus antara 1 dan 5.'],
    'kamar bukan angka' => [10, 2, 'dua', 2, [], 'rooms', 'Jumlah kamar harus berupa bilangan bulat.'],
    'tamu 0' => [10, 2, 1, 0, [], 'guests', 'Jumlah tamu harus antara 1 dan 10.'],
    'tamu 10' => [10, 2, 5, 10, [], null, null],
    'tamu 11' => [10, 2, 5, 11, [], 'guests', 'Jumlah tamu harus antara 1 dan 10.'],
    'check-in kemarin' => [-1, 2, 1, 2, [], 'check_in', 'Tanggal check-in sudah lewat.'],
    'check-in hari ini' => [0, 2, 1, 2, [], null, null],
    'tanggal mustahil' => [10, 2, 1, 2, ['check_in' => '2027-02-31', 'check_out' => '2027-03-05'], 'check_in', 'Tanggal check-in harus berformat Y-m-d.'],
    'urutan tidak dikenal' => [10, 2, 1, 2, ['sort' => 'termurah'], 'sort', 'Urutan yang dipilih tidak tersedia.'],
]);

it('menolak pencarian tanpa masa menginap dengan pesan per isian', function (): void {
    $this->getJson('/api/mobile/v1/availability')
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.check_in', ['Tanggal check-in wajib diisi.'])
        ->assertJsonPath('error.fields.check_out', ['Tanggal check-out wajib diisi.'])
        ->assertJsonPath('error.fields.rooms', ['Jumlah kamar wajib diisi.'])
        ->assertJsonPath('error.fields.guests', ['Jumlah tamu wajib diisi.']);

    // Pesan mengikuti Accept-Language.
    $this->getJson('/api/mobile/v1/availability', ['Accept-Language' => 'en'])
        ->assertUnprocessable()
        ->assertJsonPath('error.message', 'Some details are missing or invalid.')
        ->assertJsonPath('error.fields.check_in', ['The check-in date field is required.']);
});

it('memberi status yang sama dengan pencarian situs: tersedia, tarif belum diatur, habis, dan kamar terlalu kecil', function (): void {
    $nights = [$this->checkIn->toDateString(), $this->checkIn->addDay()->toDateString()];
    $available = roomFor($this->hotel, ['name' => 'Tersedia', 'sort_order' => 1, 'base_price' => 400_000]);
    ratesFrom($available, $this->checkIn, [300_000, 350_000], allotment: 4);
    // Booking yang menunggu bayar memegang stok; booking kedaluwarsa tidak.
    bookNights($available, [$nights[0]], 1, BookingStatus::Pending);
    bookNights($available, [$nights[0]], 2, BookingStatus::Expired);
    $noRate = roomFor($this->hotel, ['name' => 'Tanpa Tarif', 'sort_order' => 2]);
    ratesFrom($noRate, $this->checkIn, [300_000]);
    $zeroRate = roomFor($this->hotel, ['name' => 'Tarif Nol', 'sort_order' => 3]);
    ratesFrom($zeroRate, $this->checkIn, [300_000, 0]);
    $soldOut = roomFor($this->hotel, ['name' => 'Habis', 'sort_order' => 4]);
    ratesFrom($soldOut, $this->checkIn, [300_000, 300_000], allotment: 1);
    bookNights($soldOut, [$nights[1]], 1, BookingStatus::Paid);
    $small = roomFor($this->hotel, ['name' => 'Kecil', 'sort_order' => 5, 'capacity' => 1]);
    ratesFrom($small, $this->checkIn, [200_000, 200_000]);
    // Bila beberapa alasan berlaku, yang tidak bisa diatasi tamu yang dipakai: tarif belum diatur.
    $both = roomFor($this->hotel, ['name' => 'Tanpa Tarif dan Habis', 'sort_order' => 6]);
    ratesFrom($both, $this->checkIn, [300_000], allotment: 0);

    $response = $this->getJson(($this->search)())->assertOk();
    $rows = collect($response->json('data'))->keyBy('name');

    expect($response->json('data.0.name'))->toBe('Tersedia')
        ->and($rows['Tersedia'])->toMatchArray([
            'status' => 'available',
            'units_left' => 3,
            'subtotal' => 650_000,
            'normal_subtotal' => 800_000,
            'average_nightly_price' => 325_000,
            'minimum_rooms' => 1,
        ])
        ->and($rows['Tanpa Tarif'])->toMatchArray(['status' => 'rate_not_set', 'units_left' => 0, 'subtotal' => null, 'average_nightly_price' => null])
        ->and($rows['Tarif Nol']['status'])->toBe('rate_not_set')
        ->and($rows['Habis'])->toMatchArray(['status' => 'sold_out', 'units_left' => 0, 'subtotal' => 600_000])
        ->and($rows['Kecil'])->toMatchArray(['status' => 'too_small', 'minimum_rooms' => 2, 'subtotal' => 400_000])
        ->and($rows['Tanpa Tarif dan Habis']['status'])->toBe('rate_not_set');
});

it('mengurutkan kamar yang tersedia menurut harga dan menaruh kamar yang tidak tersedia di bawah', function (): void {
    foreach ([['Sedang', 300_000, 1], ['Murah', 200_000, 2], ['Mahal', 500_000, 3]] as [$name, $price, $order]) {
        ratesFrom(roomFor($this->hotel, ['name' => $name, 'sort_order' => $order]), $this->checkIn, [$price, $price]);
    }
    ratesFrom(roomFor($this->hotel, ['name' => 'Habis', 'sort_order' => 0]), $this->checkIn, [100_000, 100_000], allotment: 0);

    foreach ([
        'recommended' => ['Sedang', 'Murah', 'Mahal', 'Habis'],
        'price_asc' => ['Murah', 'Sedang', 'Mahal', 'Habis'],
        'price_desc' => ['Mahal', 'Sedang', 'Murah', 'Habis'],
    ] as $sort => $names) {
        $response = $this->getJson(($this->search)(['sort' => $sort]))->assertOk()->assertJsonPath('meta.sort', $sort);
        expect($response->json('data.*.name'))->toBe($names);
    }

    // Tanpa urutan: urutan yang diatur hotel.
    $this->getJson(($this->search)())->assertJsonPath('meta.sort', 'recommended');
});

it('memberi hasil yang sama dengan pencarian kamar situs untuk masa menginap yang sama', function (string $sort): void {
    $standard = roomFor($this->hotel, ['name' => 'Standard', 'sort_order' => 1]);
    ratesFrom($standard, $this->checkIn, [300_000, 320_000], allotment: 3);
    bookNights($standard, [$this->checkIn->toDateString()], 1, BookingStatus::Pending);
    ratesFrom(roomFor($this->hotel, ['name' => 'Tinggal Satu', 'sort_order' => 2]), $this->checkIn, [250_000, 250_000], allotment: 1);
    ratesFrom(roomFor($this->hotel, ['name' => 'Sempit', 'sort_order' => 3, 'capacity' => 1]), $this->checkIn, [150_000, 150_000]);
    roomFor($this->hotel, ['name' => 'Belum Bertarif', 'sort_order' => 4]);
    ratesFrom(roomFor($this->hotel, ['name' => 'Keluarga', 'sort_order' => 5, 'capacity' => 3, 'base_price' => 600_000]), $this->checkIn, [500_000, 450_000], allotment: 2);

    $site = $this->get('http://satu.dominicgroups.test/rooms?'.http_build_query([
        'check_in' => $this->checkIn->toDateString(), 'nights' => 2, 'guests' => 3, 'rooms' => 2, 'sort' => $sort,
    ]))->assertOk()->assertViewIs('hotel.rooms.search');
    $api = $this->getJson(($this->search)(['guests' => 3, 'rooms' => 2, 'sort' => $sort]))->assertOk();

    $expected = $site->viewData('results')
        ->map(fn (RoomAvailability $result): array => [$result->room->id, $result->status->value, $result->roomSubtotal(), $result->unitsLeft, $result->normalSubtotal()])
        ->all();
    $actual = collect($api->json('data'))
        ->map(fn (array $row): array => [$row['id'], $row['status'], $row['subtotal'], $row['units_left'], $row['normal_subtotal']])
        ->all();

    expect($actual)->toBe($expected)->toHaveCount(5);
})->with(['recommended', 'price_asc', 'price_desc']);

it('mencari di semua hotel dalam cakupan bila hotel tidak disebut, termasuk hotel tanpa domain', function (): void {
    ratesFrom(roomFor($this->hotel, ['name' => 'Kamar Satu']), $this->checkIn, [300_000, 300_000]);
    $other = Hotel::factory()->create(['name' => 'Hotel Dua']);
    ratesFrom(roomFor($other, ['name' => 'Kamar Dua', 'sort_order' => 0]), $this->checkIn, [200_000, 200_000]);
    $inactive = Hotel::factory()->inactive()->create();
    ratesFrom(roomFor($inactive, ['name' => 'Kamar Nonaktif']), $this->checkIn, [100_000, 100_000]);

    $this->getJson(($this->search)(['hotel_id' => null]))
        ->assertOk()
        ->assertJsonPath('meta.hotel_id', null)
        ->assertJsonPath('data.*.name', ['Kamar Satu', 'Kamar Dua'])
        ->assertJsonPath('data.1.hotel', ['id' => $other->id, 'name' => 'Hotel Dua']);

    config(['mobile.hotels' => [$other->code]]);
    $this->getJson(($this->search)(['hotel_id' => null]))->assertOk()->assertJsonPath('data.*.name', ['Kamar Dua']);
});

it('memberi harga extrabed per malam, harga per unit, dan jumlah yang masih bisa dipesan', function (): void {
    $first = $this->checkIn->toDateString();
    $second = $this->checkIn->addDay()->toDateString();
    foreach ([$first => 100_000, $second => 120_000] as $date => $price) {
        ExtrabedRate::query()->create(['hotel_id' => $this->hotel->id, 'date' => $date, 'price' => $price, 'allotment' => 9]);
    }
    $room = roomFor($this->hotel);
    // Extrabed booking yang memegang stok dikurangi dari jatah setiap malam masa menginapnya.
    bookNights($room, [$first], 1, BookingStatus::Pending, extrabeds: 6);
    bookNights($room, [$second], 1, BookingStatus::Expired, extrabeds: 9);
    $url = '/api/mobile/v1/hotels/'.$this->hotel->id.'/extrabed?check_in='.$first.'&check_out='.$this->checkIn->addDays(2)->toDateString();

    $this->getJson($url)->assertOk()->assertExactJson([
        'data' => [
            'check_in' => $first,
            'check_out' => $this->checkIn->addDays(2)->toDateString(),
            'nights' => 2,
            'available' => true,
            'units_left' => 3,
            'max_quantity' => 3,
            'price_per_unit' => 220_000,
            'nightly_prices' => [['date' => $first, 'price' => 100_000], ['date' => $second, 'price' => 120_000]],
        ],
        'meta' => [],
    ]);

    // Sisa yang banyak tetap dibatasi jumlah extrabed per booking.
    $this->getJson('/api/mobile/v1/hotels/'.$this->hotel->id.'/extrabed?check_in='.$second.'&check_out='.$this->checkIn->addDays(2)->toDateString())
        ->assertOk()
        ->assertJsonPath('data.units_left', 9)
        ->assertJsonPath('data.max_quantity', 5);
});

it('menandai extrabed tidak tersedia bila ada malam tanpa tarif atau bertarif nol', function (int $secondPrice): void {
    ExtrabedRate::query()->create(['hotel_id' => $this->hotel->id, 'date' => $this->checkIn->toDateString(), 'price' => 100_000, 'allotment' => 3]);
    if ($secondPrice >= 0) {
        ExtrabedRate::query()->create(['hotel_id' => $this->hotel->id, 'date' => $this->checkIn->addDay()->toDateString(), 'price' => $secondPrice, 'allotment' => 3]);
    }

    $this->getJson('/api/mobile/v1/hotels/'.$this->hotel->id.'/extrabed?check_in='.$this->checkIn->toDateString().'&check_out='.$this->checkIn->addDays(2)->toDateString())
        ->assertOk()
        ->assertJsonPath('data.available', false)
        ->assertJsonPath('data.max_quantity', 0)
        ->assertJsonPath('data.price_per_unit', null)
        ->assertJsonPath('data.nightly_prices.0.price', 100_000)
        ->assertJsonPath('data.nightly_prices.1.price', null);
})->with(['tanpa baris tarif' => -1, 'tarif nol' => 0]);

it('memeriksa masa menginap extrabed seperti pencarian kamar', function (): void {
    $url = '/api/mobile/v1/hotels/'.$this->hotel->id.'/extrabed';

    $this->getJson($url.'?check_in='.$this->checkIn->toDateString().'&check_out='.$this->checkIn->addDays(8)->toDateString())
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.check_out', ['Lama menginap paling lama 7 malam.']);
    $this->getJson($url)->assertUnprocessable()->assertJsonPath('error.fields.check_in', ['Tanggal check-in wajib diisi.']);
});
