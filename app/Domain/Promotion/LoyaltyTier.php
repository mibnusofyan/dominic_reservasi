<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use Illuminate\Database\Eloquent\Model;

/**
 * Aturan diskon tamu berulang; berlaku untuk seluruh grup.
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
