<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * Hasil pemeriksaan satu kamar untuk satu masa menginap. Bila beberapa alasan berlaku sekaligus, yang dipakai
 * adalah yang paling awal di daftar ini, karena alasan itu yang tidak bisa diatasi tamu dengan mengubah pencarian.
 */
enum AvailabilityStatus: string
{
    /** Ada malam tanpa baris harga, atau dengan harga 0 (belum diatur staf). Tidak bisa dipesan. */
    case RateNotSet = 'rate_not_set';

    /** Semua malam berharga, tetapi ada malam yang sisanya kurang dari jumlah kamar yang diminta. */
    case SoldOut = 'sold_out';

    /** Kapasitas kamar dikali jumlah kamar kurang dari jumlah tamu; tamu bisa menambah jumlah kamar. */
    case TooSmall = 'too_small';

    case Available = 'available';
}
