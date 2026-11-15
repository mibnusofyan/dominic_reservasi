<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Hotel\Hotel;
use App\Support\HasImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

/**
 * Promo yang ditampilkan di situs hotel (bukan kode promo; lihat PromoCode).
 */
class Promo extends Model implements HasMedia
{
    use HasImages;

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
