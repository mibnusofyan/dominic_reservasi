<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * Hasil perubahan harga dan jatah sekelompok malam.
 */
final readonly class RateUpdate
{
    /**
     * @param  int  $changed  malam yang nilainya berubah atau barisnya baru dibuat
     * @param  int  $unchanged  malam yang nilainya sudah sama
     * @param  int  $belowSold  malam yang jatahnya kini lebih kecil dari yang sudah terjual
     */
    public function __construct(
        public int $changed,
        public int $unchanged,
        public int $belowSold,
    ) {}
}
