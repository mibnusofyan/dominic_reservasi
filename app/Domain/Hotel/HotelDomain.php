<?php

declare(strict_types=1);

namespace App\Domain\Hotel;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $hotel_id
 * @property string $host
 * @property bool $is_primary
 */
class HotelDomain extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    /**
     * Nama host selalu disimpan dalam huruf kecil, sama dengan cara ResolveHotel mencarinya.
     *
     * @return Attribute<string, string>
     */
    protected function host(): Attribute
    {
        return Attribute::make(
            set: static fn (string $value): string => strtolower(trim($value)),
        );
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
