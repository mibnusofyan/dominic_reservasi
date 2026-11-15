<?php

declare(strict_types=1);

namespace App\Domain\Hotel;

use App\Domain\Booking\Booking;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Staff\Staff;
use Database\Factories\HotelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class Hotel extends Model implements HasMedia
{
    /** @use HasFactory<HotelFactory> */
    use HasFactory;

    use InteractsWithMedia;

    use SoftDeletes;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'offers_pickup' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<HotelDomain, $this>
     */
    public function domains(): HasMany
    {
        return $this->hasMany(HotelDomain::class);
    }

    /**
     * @return HasOne<HotelContent, $this>
     */
    public function content(): HasOne
    {
        return $this->hasOne(HotelContent::class);
    }

    /**
     * @return HasMany<RoomType, $this>
     */
    public function roomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class);
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return HasMany<ExtrabedRate, $this>
     */
    public function extrabedRates(): HasMany
    {
        return $this->hasMany(ExtrabedRate::class);
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Staf yang ditugaskan ke hotel ini.
     *
     * @return BelongsToMany<Staff, $this>
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'hotel_staff')->withTimestamps();
    }

    protected static function newFactory(): HotelFactory
    {
        return HotelFactory::new();
    }
}
