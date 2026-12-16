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
use Illuminate\Support\Carbon;

/**
 * Pesanan kamar. Tidak pernah dihapus; hanya berganti status.
 *
 * @property int $id
 * @property string $code
 * @property int $hotel_id
 * @property int $member_id
 * @property BookingSource $source
 * @property string|null $locale bahasa saat memesan, untuk email; kosong untuk booking lama
 * @property BookingStatus $status
 * @property Carbon $check_in_date
 * @property Carbon $check_out_date
 * @property int $guest_count
 * @property string $guest_name
 * @property string|null $guest_email
 * @property string|null $guest_phone
 * @property int $room_subtotal
 * @property int $extrabed_quantity
 * @property int $extrabed_total
 * @property int $discount_total
 * @property int $total room_subtotal + extrabed_total − discount_total
 * @property int $payment_fee biaya admin; tagihan = total + payment_fee
 * @property PickupPoint|null $pickup_point
 * @property string|null $special_request
 * @property Carbon|null $expires_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $review_invited_at kapan undangan ulasan dikirim; undangan dikirim sekali per booking
 * @property Carbon|null $cancelled_at kapan staf membatalkan booking ini; alasannya di jejak status
 * @property int|null $cancelled_by staf yang membatalkan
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

    /**
     * Status yang dilihat tamu: booking menunggu yang batas bayarnya sudah lewat dianggap kedaluwarsa walaupun jadwal
     * bookings:expire belum sempat berjalan.
     */
    public function effectiveStatus(): BookingStatus
    {
        if ($this->status === BookingStatus::Pending && $this->expires_at !== null && ! $this->expires_at->isFuture()) {
            return BookingStatus::Expired;
        }

        return $this->status;
    }

    /**
     * Ulasan boleh ditulis untuk booking lunas yang tanggal check-out-nya sudah lewat (RANCANGAN-SKEMA.md §3.8), sama
     * dengan menginap yang dihitung untuk diskon tamu berulang.
     */
    public function isReviewable(): bool
    {
        return $this->status === BookingStatus::Paid && $this->check_out_date->lt(today());
    }
}
