<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Catalog\Room;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Harga dan jatah satu kamar untuk satu malam.
 *
 * @property int $id
 * @property int $room_id
 * @property Carbon $date
 * @property int $price harga 0 berarti belum diatur staf; malam itu tidak bisa dipesan
 * @property int $allotment jumlah kamar yang dijual malam itu; sisa = jatah − terjual
 */
class RoomRate extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
