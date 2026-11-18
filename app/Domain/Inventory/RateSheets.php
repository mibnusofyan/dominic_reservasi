<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;

/**
 * Membuat lembar tarif kamar dan extrabed beserta penghitung terjualnya.
 */
final readonly class RateSheets
{
    public function __construct(private SoldRooms $soldRooms, private SoldExtrabeds $soldExtrabeds) {}

    public function room(Room $room): RoomRateSheet
    {
        return new RoomRateSheet($room, $this->soldRooms);
    }

    public function extrabeds(Hotel $hotel): ExtrabedRateSheet
    {
        return new ExtrabedRateSheet($hotel, $this->soldExtrabeds);
    }
}
