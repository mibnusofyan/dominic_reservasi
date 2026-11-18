<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Kode promo yang dimasukkan tamu saat checkout. Kuota terpakai dihitung dari BookingDiscount.
 *
 * @property int $id
 * @property int|null $hotel_id kosong = berlaku di semua hotel
 * @property string $code
 * @property string|null $description
 * @property PromoDiscountType $discount_type
 * @property int $discount_value rupiah atau persen, sesuai discount_type
 * @property int|null $max_discount batas potongan untuk tipe persen
 * @property int|null $min_spend
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int|null $quota kosong = tanpa batas
 * @property int $per_member_limit
 * @property bool $is_active
 */
class PromoCode extends Model
{
    protected $guarded = ['id'];

    /**
     * Bentuk baku kode: huruf besar tanpa spasi. Null bila isiannya kosong.
     */
    public static function normalize(mixed $input): ?string
    {
        $code = is_string($input) ? strtoupper((string) preg_replace('/\s+/', '', $input)) : '';

        return $code === '' ? null : $code;
    }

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
