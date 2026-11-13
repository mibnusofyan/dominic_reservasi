<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kredensial penyedia pembayaran. Client ID dan secret key disimpan terenkripsi.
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
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class)->withTrashed();
    }
}
