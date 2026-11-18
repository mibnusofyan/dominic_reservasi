<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Urutan tampil (kolom sort_order) yang diubah staf dengan tombol naik dan turun, seperti di sistem lama.
 */
final class SortOrder
{
    /**
     * Nomor urut berikutnya untuk baris baru di akhir kelompoknya.
     *
     * @param  Builder<covariant Model>  $siblings  semua baris sekelompok, misalnya kamar satu hotel
     */
    public static function next(Builder $siblings): int
    {
        return (int) $siblings->max('sort_order') + 1;
    }

    /**
     * Memindahkan satu baris satu langkah ke atas (-1) atau ke bawah (1) di antara baris sekelompoknya. Urutan kelompok
     * itu ditulis ulang menjadi 1..n, jadi nomor lama yang sama atau berlubang ikut rapi. Baris kelompok dikunci selama
     * pemindahan, supaya dua staf yang memindahkan bersamaan tidak menghasilkan nomor ganda.
     *
     * @param  Builder<covariant Model>  $siblings  semua baris sekelompok, termasuk $item
     * @return bool false bila baris sudah paling atas atau paling bawah
     */
    public static function move(Builder $siblings, Model $item, int $step): bool
    {
        return DB::transaction(function () use ($siblings, $item, $step): bool {
            $rows = $siblings->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get(['id', 'sort_order']);
            $ids = $rows->modelKeys();
            $from = array_search($item->getKey(), $ids, true);
            $to = $from === false ? -1 : $from + $step;

            if ($from === false || $to < 0 || $to >= count($ids)) {
                return false;
            }

            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            $current = $rows->pluck('sort_order', 'id');
            foreach ($ids as $index => $id) {
                if ((int) $current[$id] !== $index + 1) {
                    $item->newQuery()->whereKey($id)->update(['sort_order' => $index + 1]);
                }
            }

            return true;
        });
    }
}
