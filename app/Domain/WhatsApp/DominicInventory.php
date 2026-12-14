<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use App\Domain\Catalog\Facility;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomListing;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\AvailabilityStatus;
use App\Domain\Inventory\ExtrabedStock;
use App\Domain\Inventory\Stay;
use App\Http\Api\Mobile\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

/** Data publik untuk percakapan Dominic Hotel. Identitas hotel selalu ditentukan server. */
final class DominicInventory
{
    public function __construct(
        private readonly RoomListing $rooms,
        private readonly AvailabilitySearch $availability,
        private readonly ExtrabedStock $extrabeds,
    ) {}

    /** @return Builder<Hotel> */
    public static function activeHotel(): Builder
    {
        return Hotel::query()->whereKey(1)->where('code', 'DM')->where('is_active', true);
    }

    /** @return array<string, mixed> */
    public function catalog(?int $roomId = null): array
    {
        $hotel = self::activeHotel()->firstOrFail();
        $night = CarbonImmutable::today('Asia/Jakarta');
        if ($roomId !== null) {
            $room = $this->rooms->find($hotel, $roomId, $night);

            return ['rooms' => $room === null ? [] : [$this->roomDetails($room)]];
        }

        return [
            'name' => $hotel->name,
            'address' => Text::plain($hotel->address),
            'maps_url' => Text::url($hotel->maps_url),
            'facilities' => Facility::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->pluck('name')->all(),
            'rooms' => $this->rooms->forHotel($hotel, $night)->map($this->roomDetails(...))->all(),
        ];
    }

    /** @return array<string, int|string|bool> */
    private function roomDetails(Room $room): array
    {
        return [
            'id' => $room->id, 'name' => $room->name, 'capacity' => $room->capacity,
            'bed_type' => $room->bed_type->value, 'includes_breakfast' => $room->includes_breakfast,
            'allows_extrabed' => $room->allows_extrabed, 'has_wifi' => $room->has_wifi,
        ];
    }

    /** @return array<string, mixed> */
    public function search(string $checkIn, string $checkOut, int $rooms, int $guests, ?int $roomId = null, int $extraBeds = 0): array
    {
        $hotel = self::activeHotel()->firstOrFail();
        $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
        Validator::make(compact('checkIn', 'checkOut', 'rooms', 'guests', 'extraBeds'), [
            'checkIn' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'checkOut' => ['bail', 'required', 'date_format:Y-m-d', 'after:checkIn'],
            'rooms' => ['integer', 'min:1'],
            'guests' => ['integer', 'min:1'],
            'extraBeds' => ['integer', 'min:0'],
        ])->validate();

        $start = CarbonImmutable::parse($checkIn, 'Asia/Jakarta');
        $nights = (int) $start->diffInDays(CarbonImmutable::parse($checkOut, 'Asia/Jakarta'));
        if ($nights > config('booking.max_nights') || $rooms > config('booking.max_rooms')
            || $guests > config('booking.max_guests') || $extraBeds > config('booking.max_extrabeds')) {
            return ['status' => 'contact_admin', 'message' => 'Permintaan ini melebihi batas pencarian. Silakan hubungi admin hotel.'];
        }

        $stay = new Stay($start, $nights, $rooms, $guests);
        $variants = $roomId === null
            ? $this->rooms->searchable($hotel)
            : collect([$this->rooms->find($hotel, $roomId, $start)])->filter();
        $bedStock = $extraBeds > 0 && $variants->contains('allows_extrabed', true)
            ? $this->extrabeds->check($hotel->id, $stay, $extraBeds) : null;
        $results = [];
        foreach ($this->availability->forRooms($variants, $stay) as $result) {
            $item = [
                'id' => $result->room->id, 'name' => $result->room->name, 'status' => $result->status->value,
                'subtotal_idr' => $result->isAvailable() ? $result->roomSubtotal() : null,
                'message' => match ($result->status) {
                    AvailabilityStatus::Available => 'Tersedia saat dicek. Perkiraan subtotal kamar perlu dikonfirmasi admin.',
                    AvailabilityStatus::RateNotSet => 'Tarif untuk tanggal ini perlu dikonfirmasi admin.',
                    AvailabilityStatus::SoldOut => 'Jatah daring belum cukup. Silakan pilih tanggal atau varian lain.',
                    AvailabilityStatus::TooSmall => 'Kapasitas belum cukup. Apakah Anda ingin mengubah jumlah kamar?',
                },
            ];
            if ($extraBeds > 0 && $result->isAvailable()) {
                $available = $result->room->allows_extrabed && $bedStock?->isAvailable();
                $item['extra_bed'] = [
                    'status' => ! $result->room->allows_extrabed ? 'not_allowed' : ($available ? 'available' : 'unavailable'),
                    'subtotal_idr' => $available ? $bedStock->total() : null,
                ];
            }
            $results[] = $item;
        }

        return [
            'status' => $results === [] ? 'no_matching_room' : 'ok',
            'check_in' => $checkIn, 'check_out' => $checkOut, 'nights' => $nights,
            'rooms' => $rooms, 'guests' => $guests, 'extra_beds' => $extraBeds, 'variants' => $results,
        ];
    }
}
