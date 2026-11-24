<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\RoomRate;
use App\Support\HasImages;
use App\Support\UrlKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

/**
 * Jenis kamar yang dijual. Harga dan jatah per malam ada di RoomRate.
 *
 * @property int $id
 * @property int $hotel_id
 * @property int $room_type_id
 * @property string $name
 * @property string|null $description
 * @property int $capacity
 * @property BedType $bed_type
 * @property int $base_price harga normal: dipakai malam yang belum punya tarif, dan dicoret di situs bila tarif malam itu lebih murah
 * @property bool $includes_breakfast
 * @property bool $has_wifi
 * @property bool $is_smoking
 * @property bool $allows_extrabed
 * @property bool $is_active
 */
class Room extends Model implements HasMedia
{
    use HasImages;
    use SoftDeletes;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bed_type' => BedType::class,
            'capacity' => 'integer',
            'base_price' => 'integer',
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

    /**
     * Kunci alamat halaman, misalnya "15-deluxe-double".
     */
    public function urlKey(): string
    {
        return UrlKey::make($this->id, (string) $this->name);
    }
}
