<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\AvailabilityStatus;
use App\Domain\Inventory\RoomAvailability;
use App\Domain\Inventory\RoomRate;
use App\Domain\Inventory\SearchOrder;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->hotel = Hotel::factory()->create();
    $this->checkIn = CarbonImmutable::today()->addDays(10);
});

/**
 * Harga malam berurutan mulai tanggal check-in.
 *
 * @param  list<int>  $prices
 */
function ratesFrom(Room $room, CarbonImmutable $checkIn, array $prices, int $allotment = 5): void
{
    foreach ($prices as $offset => $price) {
        RoomRate::query()->create(['room_id' => $room->id, 'date' => $checkIn->addDays($offset)->toDateString(), 'price' => $price, 'allotment' => $allotment]);
    }
}

/**
 * Booking satu kamar untuk tanggal-tanggal tertentu.
 *
 * @param  list<string>  $dates
 */
function bookNights(Room $room, array $dates, int $quantity, BookingStatus $status): Booking
{
    $booking = Booking::query()->create([
        'code' => 'UJI-'.fake()->unique()->numerify('######'),
        'hotel_id' => $room->hotel_id,
        'member_id' => Member::factory()->create()->id,
        'source' => BookingSource::Web,
        'status' => $status,
        'check_in_date' => $dates[0],
        'check_out_date' => CarbonImmutable::parse($dates[array_key_last($dates)])->addDay()->toDateString(),
        'guest_count' => 2,
        'guest_name' => 'Tamu Uji',
        'room_subtotal' => 0,
        'total' => 0,
    ]);
    $line = $booking->rooms()->create(['room_id' => $room->id, 'room_name' => $room->name, 'bed_type' => $room->bed_type->value, 'quantity' => $quantity, 'subtotal' => 0]);

    foreach ($dates as $date) {
        $booking->nights()->create(['booking_room_id' => $line->id, 'room_id' => $room->id, 'date' => $date, 'quantity' => $quantity, 'unit_price' => 0]);
    }

    return $booking;
}

function searchOne(Room $room, Stay $stay): RoomAvailability
{
    $result = app(AvailabilitySearch::class)->forRooms(collect([$room]), $stay)->first();
    assert($result instanceof RoomAvailability);

    return $result;
}

/*
 * Kasus emas harga dari sistem lama (tests/Fixtures/mobile/golden_prices.php di repositori lama). Nilai
 * rooms_subtotal di sana dikunci terhadap rumus checkout situs lama. Extrabed (kini per malam, C-07) dan voucher
 * (kini kode promo, C-08) berubah aturannya, jadi bagian itu disusun ulang bersama rincian harga checkout.
 */
dataset('kasus emas subtotal kamar', [
    'satu kamar, dua malam' => [[300_000, 300_000], 1, 600_000],
    'dua kamar, tiga malam dengan harga berbeda' => [[300_000, 450_000, 350_000], 2, 2_200_000],
    'kasus extrabed, bagian kamarnya' => [[300_000, 300_000], 1, 600_000],
    'kasus voucher, bagian kamarnya' => [[500_000], 1, 500_000],
    'kasus dua kamar dengan extrabed dan voucher, bagian kamarnya' => [[300_000, 400_000], 2, 1_400_000],
]);

it('menghitung subtotal kamar sama dengan kasus emas harga', function (array $prices, int $rooms, int $expected): void {
    $room = roomFor($this->hotel, ['capacity' => 2]);
    ratesFrom($room, $this->checkIn, $prices);

    $result = searchOne($room, new Stay($this->checkIn, count($prices), $rooms, $rooms));

    expect($result->status)->toBe(AvailabilityStatus::Available)
        ->and($result->roomSubtotal())->toBe($expected);
})->with('kasus emas subtotal kamar');

it('tersedia bila setiap malam berharga dan sisanya cukup', function (): void {
    $room = roomFor($this->hotel, ['capacity' => 2, 'base_price' => 400_000]);
    RoomRate::query()->create(['room_id' => $room->id, 'date' => $this->checkIn->toDateString(), 'price' => 300_000, 'allotment' => 3]);
    RoomRate::query()->create(['room_id' => $room->id, 'date' => $this->checkIn->addDay()->toDateString(), 'price' => 350_000, 'allotment' => 2]);

    $result = searchOne($room, new Stay($this->checkIn, 2, 2, 4));

    expect($result->status)->toBe(AvailabilityStatus::Available)
        ->and($result->nightlyPrices)->toBe([$this->checkIn->toDateString() => 300_000, $this->checkIn->addDay()->toDateString() => 350_000])
        ->and($result->unitsLeft)->toBe(2)
        ->and($result->pricePerRoom())->toBe(650_000)
        ->and($result->roomSubtotal())->toBe(1_300_000)
        ->and($result->normalSubtotal())->toBe(1_600_000);
});

it('mengurangi sisa dengan booking yang menunggu pembayaran atau sudah lunas', function (): void {
    $room = roomFor($this->hotel);
    ratesFrom($room, $this->checkIn, [300_000, 300_000], allotment: 2);
    bookNights($room, [$this->checkIn->toDateString()], 1, BookingStatus::Pending);
    bookNights($room, [$this->checkIn->addDay()->toDateString()], 1, BookingStatus::Paid);

    expect(searchOne($room, new Stay($this->checkIn, 2, 1, 2))->status)->toBe(AvailabilityStatus::Available)
        ->and(searchOne($room, new Stay($this->checkIn, 2, 1, 2))->unitsLeft)->toBe(1)
        ->and(searchOne($room, new Stay($this->checkIn, 2, 2, 2))->status)->toBe(AvailabilityStatus::SoldOut);
});

it('tidak menghitung booking yang kedaluwarsa, gagal, atau dibatalkan', function (): void {
    $room = roomFor($this->hotel);
    ratesFrom($room, $this->checkIn, [300_000], allotment: 2);

    foreach ([BookingStatus::Expired, BookingStatus::Failed, BookingStatus::Cancelled] as $status) {
        bookNights($room, [$this->checkIn->toDateString()], 2, $status);
    }

    expect(searchOne($room, new Stay($this->checkIn, 1, 2, 2))->unitsLeft)->toBe(2);
});

it('habis bila satu malam saja sisanya kurang', function (): void {
    $room = roomFor($this->hotel);
    RoomRate::query()->create(['room_id' => $room->id, 'date' => $this->checkIn->toDateString(), 'price' => 300_000, 'allotment' => 5]);
    RoomRate::query()->create(['room_id' => $room->id, 'date' => $this->checkIn->addDay()->toDateString(), 'price' => 300_000, 'allotment' => 0]);

    $result = searchOne($room, new Stay($this->checkIn, 2, 1, 2));

    expect($result->status)->toBe(AvailabilityStatus::SoldOut)
        ->and($result->unitsLeft)->toBe(0)
        ->and($result->roomSubtotal())->toBe(600_000);
});

it('belum bisa dipesan bila ada malam tanpa harga atau berharga 0', function (): void {
    $missing = roomFor($this->hotel, ['name' => 'Tanpa Baris']);
    ratesFrom($missing, $this->checkIn, [300_000]);
    $zero = roomFor($this->hotel, ['name' => 'Harga Nol']);
    ratesFrom($zero, $this->checkIn, [300_000, 0]);

    foreach ([$missing, $zero] as $room) {
        $result = searchOne($room, new Stay($this->checkIn, 2, 1, 2));

        expect($result->status)->toBe(AvailabilityStatus::RateNotSet)
            ->and($result->pricePerRoom())->toBeNull()
            ->and($result->roomSubtotal())->toBeNull()
            ->and($result->isAvailable())->toBeFalse();
    }
});

it('meminta tambahan kamar bila tamu melebihi kapasitas', function (): void {
    $room = roomFor($this->hotel, ['capacity' => 2]);
    ratesFrom($room, $this->checkIn, [300_000]);

    $tooSmall = searchOne($room, new Stay($this->checkIn, 1, 1, 5));

    expect($tooSmall->status)->toBe(AvailabilityStatus::TooSmall)
        ->and($tooSmall->minimumRooms())->toBe(3)
        ->and(searchOne($room, new Stay($this->checkIn, 1, 3, 5))->status)->toBe(AvailabilityStatus::Available);
});

it('mendahulukan alasan yang tidak bisa diatasi dengan mengubah jumlah kamar', function (): void {
    $room = roomFor($this->hotel, ['capacity' => 2]);
    RoomRate::query()->create(['room_id' => $room->id, 'date' => $this->checkIn->toDateString(), 'price' => 300_000, 'allotment' => 0]);

    // Belum berharga lebih dulu daripada habis, dan habis lebih dulu daripada kapasitas kurang.
    expect(searchOne($room, new Stay($this->checkIn, 2, 1, 5))->status)->toBe(AvailabilityStatus::RateNotSet)
        ->and(searchOne($room, new Stay($this->checkIn, 1, 1, 5))->status)->toBe(AvailabilityStatus::SoldOut);
});

it('hanya menghitung malam check-in sampai sehari sebelum check-out, untuk kamar itu saja', function (): void {
    $room = roomFor($this->hotel);
    $other = roomFor($this->hotel, ['name' => 'Kamar Lain']);
    ratesFrom($room, $this->checkIn->subDay(), [0, 300_000, 300_000, 0], allotment: 1);
    ratesFrom($other, $this->checkIn, [300_000, 300_000], allotment: 1);
    bookNights($room, [$this->checkIn->subDay()->toDateString(), $this->checkIn->addDays(2)->toDateString()], 1, BookingStatus::Paid);
    bookNights($other, [$this->checkIn->toDateString()], 1, BookingStatus::Paid);

    $results = app(AvailabilitySearch::class)->forRooms(collect([$room, $other]), new Stay($this->checkIn, 2, 1, 2));

    expect($results->map(fn (RoomAvailability $result): string => $result->status->value)->all())->toBe(['available', 'sold_out'])
        ->and($results->first()?->roomSubtotal())->toBe(600_000);
});

it('menaruh kamar yang tersedia di atas lalu mengurutkan menurut harga', function (): void {
    $rooms = collect([
        ['Habis', 100_000, 0],
        ['Sedang', 300_000, 5],
        ['Murah', 200_000, 5],
        ['Mahal', 500_000, 5],
        ['Sama Murah', 200_000, 5],
    ])->map(function (array $row, int $index): Room {
        $room = roomFor($this->hotel, ['name' => $row[0], 'sort_order' => $index]);
        ratesFrom($room, $this->checkIn, [$row[1]], allotment: $row[2]);

        return $room;
    });
    $results = app(AvailabilitySearch::class)->forRooms($rooms, new Stay($this->checkIn, 1, 1, 2));
    $names = fn (SearchOrder $order): array => $order->apply($results)->map(fn (RoomAvailability $result): string => $result->room->name)->all();

    expect($names(SearchOrder::Recommended))->toBe(['Sedang', 'Murah', 'Mahal', 'Sama Murah', 'Habis'])
        ->and($names(SearchOrder::PriceAsc))->toBe(['Murah', 'Sama Murah', 'Sedang', 'Mahal', 'Habis'])
        ->and($names(SearchOrder::PriceDesc))->toBe(['Mahal', 'Sedang', 'Murah', 'Sama Murah', 'Habis'])
        ->and(SearchOrder::fromQuery('price_desc'))->toBe(SearchOrder::PriceDesc)
        ->and(SearchOrder::fromQuery('acak'))->toBe(SearchOrder::Recommended)
        ->and(SearchOrder::fromQuery(['price_asc']))->toBe(SearchOrder::Recommended);
});

it('menghitung tanggal malam dan check-out masa menginap', function (): void {
    $stay = new Stay(CarbonImmutable::parse('2026-12-30 15:00'), 3, 1, 2);

    expect($stay->nightDates())->toBe(['2026-12-30', '2026-12-31', '2027-01-01'])
        ->and($stay->checkOut()->toDateString())->toBe('2027-01-02')
        ->and($stay->checkIn->format('H:i'))->toBe('00:00');

    expect(fn () => new Stay(CarbonImmutable::today(), 0, 1, 1))->toThrow(InvalidArgumentException::class);
});
