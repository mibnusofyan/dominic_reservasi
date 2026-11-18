<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Harga dan jatah untuk satu malam: tarif kamar (RoomRate) atau tarif extrabed sebuah hotel (ExtrabedRate).
 *
 * @property int $id
 * @property Carbon $date
 * @property int $price harga 0 berarti belum diatur staf; malam itu tidak bisa dipesan
 * @property int $allotment jumlah yang dijual malam itu; sisa = jatah − terjual
 */
abstract class NightlyRate extends Model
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
}
