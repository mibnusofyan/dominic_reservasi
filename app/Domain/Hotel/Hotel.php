<?php

declare(strict_types=1);

namespace App\Domain\Hotel;

use Database\Factories\HotelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class Hotel extends Model
{
    /** @use HasFactory<HotelFactory> */
    use HasFactory;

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

    protected static function newFactory(): HotelFactory
    {
        return HotelFactory::new();
    }
}
