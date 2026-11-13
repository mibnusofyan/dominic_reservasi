<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kode promo yang dimasukkan tamu saat checkout. Kuota terpakai dihitung dari BookingDiscount.
 */
class PromoCode extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_type' => PromoDiscountType::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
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
     * @return BelongsTo<Staff, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    /**
     * @return HasMany<BookingDiscount, $this>
     */
    public function bookingDiscounts(): HasMany
    {
        return $this->hasMany(BookingDiscount::class);
    }
}
