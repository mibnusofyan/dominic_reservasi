<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * Keadaan satu malam di kalender harga, dengan aturan yang sama seperti pencarian kamar.
 */
enum NightState: string
{
    /** Belum ada baris tarif; malam itu tidak bisa dipesan. */
    case NotSet = 'not_set';

    /** Harga 0; malam itu tidak bisa dipesan. */
    case NotForSale = 'not_for_sale';

    /** Jatah sudah habis terjual. */
    case SoldOut = 'sold_out';

    case Open = 'open';
}
