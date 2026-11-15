<?php

declare(strict_types=1);

namespace App\Domain\Hotel;

use App\Support\HasImages;
use App\Support\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

/**
 * Teks beranda satu hotel. Teks dua bahasa disimpan sebagai JSON per kolom.
 */
class HotelContent extends Model implements HasMedia
{
    use HasImages;
    use Translatable;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'overview_title' => 'array',
            'overview_description' => 'array',
            'section_titles' => 'array',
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
