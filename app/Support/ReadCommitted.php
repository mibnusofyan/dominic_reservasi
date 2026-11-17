<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Transaksi dengan isolasi READ COMMITTED, untuk pembuatan booking (RANCANGAN-SKEMA.md §3.5).
 *
 * Dengan REPEATABLE READ (bawaan MariaDB), pembacaan biasa memakai potret data sejak pembacaan pertama transaksi,
 * sehingga booking yang di-commit transaksi lain selama menunggu kunci bisa tidak terlihat. READ COMMITTED membaca
 * data terbaru di setiap pernyataan, dan kunci FOR UPDATE tidak ikut mengunci celah indeks.
 */
final class ReadCommitted
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function transaction(Closure $callback): mixed
    {
        // Isolasi hanya bisa diatur sebelum transaksi dimulai. Di dalam transaksi yang sudah berjalan (misalnya tes
        // yang dibungkus transaksi), transaksi ini menjadi savepoint dengan isolasi transaksi luarnya.
        if (DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        return DB::transaction($callback);
    }
}
