<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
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
    /** Bentuk kode yang bisa dibuat staf: huruf besar, angka, dan tanda hubung, 3 sampai 30 karakter. */
    public const string CODE_PATTERN = '/^[A-Z0-9-]{3,30}$/';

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
     * Besar potongan untuk panel admin, misalnya "Rp50.000" atau "10%, paling banyak Rp100.000".
     */
    public function discountLabel(): string
    {
        if ($this->discount_type === PromoDiscountType::Fixed) {
            return Money::rupiah($this->discount_value);
        }

        return $this->discount_value.'%'.($this->max_discount !== null ? ', paling banyak '.Money::rupiah($this->max_discount) : '');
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

    /**
     * Pemakaian yang dihitung untuk kuota dan batas per member: booking yang masih menunggu atau lunas, seperti stok.
     * Booking yang kedaluwarsa, gagal, atau dibatalkan mengembalikan kuotanya.
     *
     * @return HasMany<BookingDiscount, $this>
     */
    public function holdingUses(): HasMany
    {
        return $this->bookingDiscounts()->whereHas('booking', fn (Builder $booking) => $booking->whereIn('status', BookingStatus::holdingInventory()));
    }
}
