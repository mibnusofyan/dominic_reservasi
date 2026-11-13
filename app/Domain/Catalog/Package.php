<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paket yang ditawarkan hotel.
 */
class Package extends Model
{
    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
