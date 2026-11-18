<?php

declare(strict_types=1);

namespace App\Domain\Member;

use App\Domain\Booking\Booking;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ulasan tamu untuk satu hotel; satu ulasan per booking. Tampil di situs setelah dimoderasi staf hotel.
 *
 * @property int $id
 * @property int $booking_id
 * @property int $member_id
 * @property int $hotel_id
 * @property int $rating 1 sampai 5
 * @property string|null $comment
 * @property ReviewStatus $status
 * @property string|null $reply balasan hotel
 * @property int|null $replied_by
 * @property Carbon|null $replied_at
 * @property Carbon|null $published_at
 */
class Review extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'status' => ReviewStatus::class,
            'replied_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function replier(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'replied_by')->withTrashed();
    }
}
