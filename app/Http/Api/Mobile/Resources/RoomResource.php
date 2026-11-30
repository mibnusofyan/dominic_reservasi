<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Resources;

use App\Domain\Catalog\Room;
use App\Domain\Inventory\RoomAvailability;
use App\Http\Api\Mobile\Support\ImageSet;
use App\Http\Api\Mobile\Support\Text;

/**
 * Bentuk JSON kamar (KONTRAK-API.md §3.3–§3.5). Relasi yang dipakai harus sudah dimuat: hotel, roomType, dan media.
 */
final class RoomResource
{
    /**
     * Bagian yang sama di katalog dan hasil ketersediaan.
     *
     * @return array<string, mixed>
     */
    public static function card(Room $room): array
    {
        return [
            'id' => $room->id,
            'hotel' => HotelResource::ref($room->hotel),
            'name' => $room->name,
            'type' => $room->roomType->name,
            'capacity' => $room->capacity,
            'bed_type' => $room->bed_type->value,
            'includes_breakfast' => $room->includes_breakfast,
            'has_wifi' => $room->has_wifi,
            'is_smoking' => $room->is_smoking,
            'allows_extrabed' => $room->allows_extrabed,
            'base_price' => $room->base_price,
            'image' => ImageSet::first($room->imageSet('images')),
        ];
    }

    /**
     * Kamar di katalog (GET /rooms), dari RoomListing: ditambah harga malam ini, atau harga normal bila malam ini belum
     * punya tarif, sama dengan daftar kamar situs.
     *
     * @return array<string, mixed>
     */
    public static function catalog(Room $room): array
    {
        return self::card($room) + ['nightly_price' => (int) $room->getAttribute('nightly_price')];
    }

    /**
     * Detail kamar (GET /rooms/{id}): kartu katalog, deskripsi, dan semua fotonya.
     *
     * @return array<string, mixed>
     */
    public static function detail(Room $room): array
    {
        return self::catalog($room) + [
            'description' => Text::plain($room->description),
            'images' => ImageSet::all($room->imageSet('images')),
        ];
    }

    /**
     * Satu kamar di GET /availability, dari AvailabilitySearch.
     *
     * @return array<string, mixed>
     */
    public static function availability(RoomAvailability $result): array
    {
        $pricePerRoom = $result->pricePerRoom();

        return self::card($result->room) + [
            'status' => $result->status->value,
            'units_left' => $result->unitsLeft,
            'subtotal' => $result->roomSubtotal(),
            'normal_subtotal' => $result->normalSubtotal(),
            'average_nightly_price' => $pricePerRoom === null ? null : (int) round($pricePerRoom / $result->stay->nights),
            'minimum_rooms' => $result->minimumRooms(),
        ];
    }
}
