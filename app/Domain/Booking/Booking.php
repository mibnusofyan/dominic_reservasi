<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Member\Review;
use App\Domain\Payment\Payment;
use App\Domain\Promotion\BookingDiscount;
use App\Domain\Staff\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Pesanan kamar. Tidak pernah dihapus; hanya berganti status.
 */
class Booking extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => BookingSource::class,
            'status' => BookingStatus::class,
            'pickup_point' => PickupPoint::class,
            'check_in_date' => 'date',
            'check_out_date' => 'date',
            'review_invited_at' => 'datetime',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    /**
     * @return HasMany<BookingRoom, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(BookingRoom::class);
    }

    /**
     * @return HasMany<BookingNight, $this>
     */
    public function nights(): HasMany
    {
        return $this->hasMany(BookingNight::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<BookingDiscount, $this>
     */
    public function discounts(): HasMany
    {
        return $this->hasMany(BookingDiscount::class);
    }

    /**
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'cancelled_by')->withTrashed();
    }
}
