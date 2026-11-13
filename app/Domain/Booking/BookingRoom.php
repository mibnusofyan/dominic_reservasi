<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Room;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu jenis kamar di dalam booking, dengan salinan nama dan jenis tempat tidurnya.
 */
class BookingRoom extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bed_type' => BedType::class,
        ];
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    /**
     * @return HasMany<BookingNight, $this>
     */
    public function nights(): HasMany
    {
        return $this->hasMany(BookingNight::class);
    }
}
