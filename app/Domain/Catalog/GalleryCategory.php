<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Hotel\Hotel;
use App\Support\UrlKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori galeri; kategori tanpa induk adalah kategori utama.
 */
class GalleryCategory extends Model
{
    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    /**
     * @return BelongsTo<GalleryCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(GalleryCategory::class, 'parent_id');
    }

    /**
     * @return HasMany<GalleryCategory, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(GalleryCategory::class, 'parent_id');
    }

    /**
     * @return HasMany<GalleryItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(GalleryItem::class);
    }

    /**
     * Kunci alamat halaman, misalnya "15-deluxe-double".
     */
    public function urlKey(): string
    {
        return UrlKey::make($this->id, (string) $this->name);
    }
}
