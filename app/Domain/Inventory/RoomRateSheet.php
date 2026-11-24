<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Catalog\Room;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Harga dan jatah sebuah kamar per malam (room_rates; matriks fitur E-13). Terjual dihitung sama dengan pencarian
 * kamar (SoldRooms).
 */
final readonly class RoomRateSheet implements RateSheet
{
    public const string LOG = 'rates';

    public function __construct(public Room $room, private SoldRooms $soldRooms) {}

    /**
     * @return Builder<RoomRate>
     */
    public function rates(): Builder
    {
        return RoomRate::query()->where('room_id', $this->room->id);
    }

    public function owner(): array
    {
        return ['room_id' => $this->room->id];
    }

    public function subject(): Model
    {
        return $this->room;
    }

    public function hotelId(): int
    {
        return $this->room->hotel_id;
    }

    public function logName(): string
    {
        return self::LOG;
    }

    public function sold(string $from, string $to): array
    {
        return $this->soldRooms->between([$this->room->id], $from, $to)[$this->room->id] ?? [];
    }
}
