<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Booking\Booking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Satu tagihan ke penyedia pembayaran. Satu booking bisa punya beberapa tagihan.
 *
 * @property int $id
 * @property int $booking_id
 * @property GatewayCode $gateway
 * @property int|null $payment_account_id akun Doku yang membuat tagihan; kosong untuk tagihan lama, tiruan, dan sandbox
 * @property string|null $invoice_number
 * @property int $amount
 * @property PaymentStatus $status
 * @property string|null $method
 * @property string|null $checkout_url
 * @property string|null $gateway_reference
 * @property int|null $paid_amount nominal dari Doku; juga dicatat bila pembayaran datang setelah tagihan ditutup
 * @property Carbon|null $expires_at
 * @property Carbon|null $paid_at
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
