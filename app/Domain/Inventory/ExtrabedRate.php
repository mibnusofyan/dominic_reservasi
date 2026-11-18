<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tarif dan jatah extrabed satu hotel untuk satu malam.
 *
 * @property int $hotel_id
 */
class ExtrabedRate extends NightlyRate
{
    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
