<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Hotel\Hotel;
use App\Support\HasImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

/**
 * Isi sederhana situs hotel dengan nama, deskripsi teks biasa, satu gambar (koleksi "image"), dan urutan tampil:
 * fasilitas, paket, dan promo, yang tabelnya sama persis.
 *
 * @property int $id
 * @property int $hotel_id
 * @property string $name
 * @property string|null $description
 * @property int $sort_order
 */
abstract class CatalogItem extends Model implements HasMedia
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
