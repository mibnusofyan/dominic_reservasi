<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kredensial penyedia pembayaran. Client ID dan secret key disimpan terenkripsi.
 *
 * @property int $id
 * @property GatewayCode $gateway
 * @property int|null $hotel_id
 * @property int $fee Biaya admin dalam rupiah, ditambahkan ke tagihan tamu.
 * @property int $due_minutes Batas bayar, juga lamanya kamar ditahan untuk booking yang menunggu bayar.
 * @property bool $is_active
 * @property string $client_id
 * @property string $secret_key
 */
class PaymentAccount extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['client_id', 'secret_key'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => GatewayCode::class,
            'client_id' => 'encrypted',
            'secret_key' => 'encrypted',
            'fee' => 'integer',
            'due_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Akun Doku aktif yang dipakai sebuah hotel: akun khusus hotel didahulukan daripada akun untuk semua hotel.
     *
     * @param  list<string>  $columns
     */
    public static function activeDokuFor(int $hotelId, array $columns = ['*']): ?self
    {
        return self::query()
            ->where('gateway', GatewayCode::Doku)
            ->where('is_active', true)
            ->where(fn ($query) => $query->where('hotel_id', $hotelId)->orWhereNull('hotel_id'))
            ->orderByRaw('hotel_id IS NULL')
            ->first($columns);
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class)->withTrashed();
    }
}
