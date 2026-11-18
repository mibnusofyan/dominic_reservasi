<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Catalog\Room;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Harga dan jatah satu kamar untuk satu malam.
 *
 * @property int $room_id
 */
class RoomRate extends NightlyRate
{
    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
