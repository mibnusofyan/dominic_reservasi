<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\RoomRate;
use App\Domain\Member\Member;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Uji konkurensi memakai proses sungguhan, jadi datanya harus di-commit: tanpa RefreshDatabase.
pest()->extend(TestCase::class)->in('Concurrency');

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

/**
 * Harga dan jatah kamar untuk malam-malam berurutan mulai tanggal tertentu.
 *
 * @param  list<int>  $prices
 */
function ratesFrom(Room $room, CarbonImmutable $from, array $prices, int $allotment = 5): void
{
    foreach ($prices as $offset => $price) {
        RoomRate::query()->create(['room_id' => $room->id, 'date' => $from->addDays($offset)->toDateString(), 'price' => $price, 'allotment' => $allotment]);
    }
}

/**
 * Booking yang memegang kamar untuk tanggal-tanggal tertentu, dengan extrabed bila diminta.
 *
 * @param  list<string>  $dates
 */
function bookNights(Room $room, array $dates, int $quantity, BookingStatus $status, int $extrabeds = 0): Booking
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
        'extrabed_quantity' => $extrabeds,
        'total' => 0,
    ]);
    $line = $booking->rooms()->create(['room_id' => $room->id, 'room_name' => $room->name, 'bed_type' => $room->bed_type->value, 'quantity' => $quantity, 'subtotal' => 0]);

    foreach ($dates as $date) {
        $booking->nights()->create(['booking_room_id' => $line->id, 'room_id' => $room->id, 'date' => $date, 'quantity' => $quantity, 'unit_price' => 0]);
    }

    return $booking;
}
