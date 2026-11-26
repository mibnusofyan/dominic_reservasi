<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan satu permintaan atau notifikasi penyedia pembayaran, tanpa data pribadi. Dihapus otomatis setelah masa simpan
 * di config/payment.php (model:prune setiap malam, routes/console.php); tagihannya sendiri tetap disimpan.
 */
class PaymentLog extends Model
{
    use MassPrunable;

    protected $guarded = ['id'];

    /**
     * Catatan yang lebih tua dari masa simpan.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subMonths((int) config('payment.log_retention_months')));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PaymentLogType::class,
            'request' => 'array',
            'response' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
