<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Booking\Booking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu tagihan ke penyedia pembayaran. Satu booking bisa punya beberapa tagihan.
 */
class Payment extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => GatewayCode::class,
            'status' => PaymentStatus::class,
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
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
     * @return HasMany<PaymentLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(PaymentLog::class);
    }
}
