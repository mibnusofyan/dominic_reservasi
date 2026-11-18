<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use Illuminate\Database\Eloquent\Model;

/**
 * Aturan diskon tamu berulang; berlaku untuk seluruh grup. Angkanya data, bukan kode, supaya bisa diganti tanpa rilis
 * (MATRIKS-FITUR.md A.7).
 *
 * @property int $id
 * @property int $min_paid_stays
 * @property int $discount_percent
 * @property int|null $max_discount
 * @property bool $is_active
 */
class LoyaltyTier extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
