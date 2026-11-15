<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\RoomRate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Jenis kamar yang dijual. Harga dan jatah per malam ada di RoomRate.
 */
class Room extends Model implements HasMedia
{
    use InteractsWithMedia;
    use SoftDeletes;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bed_type' => BedType::class,
            'includes_breakfast' => 'boolean',
            'has_wifi' => 'boolean',
            'is_smoking' => 'boolean',
            'allows_extrabed' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return HasMany<RoomRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(RoomRate::class);
    }
}
