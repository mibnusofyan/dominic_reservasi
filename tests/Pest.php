<?php

declare(strict_types=1);

use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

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
