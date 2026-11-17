<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tarif dan jatah extrabed satu hotel untuk satu malam.
 *
 * @property int $id
 * @property int $hotel_id
 * @property Carbon $date
 * @property int $price harga 0 berarti belum diatur staf; malam itu extrabed tidak bisa dipesan
 * @property int $allotment jumlah extrabed yang dijual malam itu; sisa = jatah − terjual
 */
class ExtrabedRate extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
