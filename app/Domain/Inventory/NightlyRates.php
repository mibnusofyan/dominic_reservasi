<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;

/**
 * Perubahan harga dan jatah per malam oleh staf, untuk kamar (matriks fitur E-13) maupun extrabed (E-14). K-09: staf
 * mengisi jatah, sistem menghitung terjual dan sisa. Nilai yang kosong tidak diubah, dan malam yang belum punya baris
 * tarif dibuat dengan nilai yang kosong diisi 0: harga 0 berarti belum dijual, jatah 0 berarti habis. Malam yang sudah
 * lewat tidak bisa diubah.
 *
 * Baris tarif dikunci urut tanggal, sama dengan urutan kunci saat booking dibuat (tarif kamar, lalu tarif extrabed),
 * jadi perubahan jatah yang bersamaan dengan booking kamar atau extrabed terakhir berjalan bergiliran. Setiap perubahan
 * dicatat di jejak audit (matriks fitur E-26), dengan nilai lama dan baru setiap malam.
 */
final class NightlyRates
{
    public const int MAX_NIGHTS = 366;

    public const int MAX_PRICE = 100_000_000;

    public const int MAX_ALLOTMENT = 999;

    /**
     * @param  list<CarbonImmutable>  $nights  malam yang diubah, hari ini atau sesudahnya
     * @param  array<string, mixed>  $context  keterangan tambahan untuk jejak, misalnya rentang dan hari pada ubah massal
     */
    public function apply(RateSheet $sheet, array $nights, ?int $price, ?int $allotment, Staff $staff, array $context = []): RateUpdate
    {
        $dates = collect($nights)->map(fn (CarbonImmutable $night): string => $night->toDateString())->unique()->sort()->values()->all();

        if ($dates === [] || count($dates) > self::MAX_NIGHTS) {
            throw new InvalidArgumentException('Jumlah malam harus antara 1 dan '.self::MAX_NIGHTS.'.');
        }
        if ($dates[0] < today()->toDateString()) {
            throw new InvalidArgumentException('Malam yang sudah lewat tidak bisa diubah.');
        }
        if ($price === null && $allotment === null) {
            throw new InvalidArgumentException('Isi harga, jatah, atau keduanya.');
        }

        // Untuk malam yang belum punya baris tarif, FOR UPDATE mengunci celah indeksnya. Dua perubahan bersamaan pada malam
        // kosong yang sama lalu saling menunggu saat menyisipkan, dan MariaDB membatalkan salah satunya (deadlock). Yang
        // dibatalkan diulang dari awal; pada ulangan barisnya sudah ada, jadi nilai lamanya tercatat benar di jejak.
        return DB::transaction(function () use ($sheet, $dates, $price, $allotment, $staff, $context): RateUpdate {
            $existing = $sheet->rates()
                ->whereIn('date', $dates)
                ->orderBy('date')
                ->lockForUpdate()
                ->get(['id', 'date', 'price', 'allotment'])
                ->keyBy(fn (NightlyRate $rate): string => $rate->date->toDateString());

            $now = now();
            $rows = [];
            $changes = [];

            foreach ($dates as $date) {
                $old = $existing->get($date);
                $newPrice = $price ?? $old->price ?? 0;
                $newAllotment = $allotment ?? $old->allotment ?? 0;

                if ($old !== null && $old->price === $newPrice && $old->allotment === $newAllotment) {
                    continue;
                }

                $rows[] = $sheet->owner() + ['date' => $date, 'price' => $newPrice, 'allotment' => $newAllotment, 'created_at' => $now, 'updated_at' => $now];
                $changes[] = [
                    'date' => $date,
                    'from' => $old === null ? null : ['price' => $old->price, 'allotment' => $old->allotment],
                    'to' => ['price' => $newPrice, 'allotment' => $newAllotment],
                ];
            }

            if ($changes !== []) {
                $sheet->rates()->getModel()->newQuery()->upsert($rows, [...array_keys($sheet->owner()), 'date'], ['price', 'allotment', 'updated_at']);

                activity($sheet->logName())
                    ->performedOn($sheet->subject())
                    ->causedBy($staff)
                    ->event('updated')
                    ->withProperties($context + ['price' => $price, 'allotment' => $allotment, 'changes' => $changes, 'hotel_id' => $sheet->hotelId()])
                    ->log(self::describe($changes));
            }

            $sold = $sheet->sold($dates[0], $dates[count($dates) - 1]);
            $finalAllotment = fn (string $date): int => $allotment ?? $existing->get($date)->allotment ?? 0;
            $belowSold = count(array_filter($dates, fn (string $date): bool => ($sold[$date] ?? 0) > $finalAllotment($date)));

            return new RateUpdate(count($rows), count($dates) - count($rows), $belowSold);
        }, attempts: 3);
    }

    /**
     * Riwayat perubahan harga dan jatah sebuah lembar tarif, terbaru lebih dulu.
     *
     * @return Collection<int, Activity>
     */
    public function history(RateSheet $sheet, int $limit = 20): Collection
    {
        return Activity::query()->inLog($sheet->logName())->forSubject($sheet->subject())->with('causer')->latest('id')->limit($limit)->get();
    }

    /**
     * Ringkasan menurut nilai yang benar-benar berubah, bukan isian yang dikirim: formulir satu malam selalu mengirim
     * harga dan jatah yang sudah terisi, walau staf hanya mengubah salah satunya. Malam yang baru dibuat mendapat
     * keduanya.
     *
     * @param  non-empty-list<array{date: string, from: array{price: int, allotment: int}|null, to: array{price: int, allotment: int}}>  $changes
     */
    private static function describe(array $changes): string
    {
        $changed = fn (string $field): bool => collect($changes)
            ->contains(fn (array $change): bool => $change['from'] === null || $change['from'][$field] !== $change['to'][$field]);

        $what = match (true) {
            $changed('price') && $changed('allotment') => 'Harga dan jatah',
            $changed('price') => 'Harga',
            default => 'Jatah',
        };

        return $what.' diubah untuk '.count($changes).' malam';
    }
}
