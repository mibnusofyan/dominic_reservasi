<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Staff\Staff;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Jejak perubahan yang dibuat staf di panel admin (matriks fitur E-26), di tabel activity_log. Setiap catatan menyimpan:
 * - pelakunya, selalu diisi eksplisit, karena tanpa itu paket audit memakai pengguna yang sedang masuk;
 * - nama data yang diubah (label), supaya catatan tetap terbaca setelah datanya dihapus;
 * - hotelnya, bila data itu milik satu hotel;
 * - daftar perubahan yang bisa dibaca, misalnya "Harga normal: Rp400.000 → Rp450.000".
 */
final class ChangeLog
{
    /**
     * @param  list<string>  $changes
     */
    public function record(string $log, Model $subject, Staff $actor, string $event, string $description, string $label, array $changes = [], ?int $hotelId = null): void
    {
        $properties = array_filter(
            ['label' => $label, 'hotel_id' => $hotelId, 'changes' => $changes === [] ? null : $changes],
            static fn (mixed $value): bool => $value !== null,
        );

        activity($log)
            ->performedOn($subject)
            ->causedBy($actor)
            ->event($event)
            ->withProperties($properties)
            ->log($description);
    }

    /**
     * Catatan satu data, terbaru lebih dulu.
     *
     * @return Collection<int, Activity>
     */
    public function of(string $log, Model $subject, int $limit = 20): Collection
    {
        return Activity::query()->inLog($log)->forSubject($subject)->with('causer')->latest('id')->limit($limit)->get();
    }

    /**
     * Catatan satu log untuk semua datanya, terbaru lebih dulu.
     *
     * @return Collection<int, Activity>
     */
    public function latest(string $log, int $limit = 20): Collection
    {
        return Activity::query()->inLog($log)->with('causer')->latest('id')->limit($limit)->get();
    }

    /**
     * Perubahan yang bisa dibaca dari dua potret nilai yang sudah diformat. Nilai berlabel teks ditulis "Label: lama → baru"
     * (kosong menjadi "—"); nilai berlabel fungsi, seperti ya atau tidak dan teks panjang, ditulis dengan kalimat dari
     * fungsi itu, yang menerima nilai barunya.
     *
     * @param  array<string, string|bool|null>  $before
     * @param  array<string, string|bool|null>  $after
     * @param  array<string, string|Closure(string|bool|null): string>  $labels  urutan dan label setiap nilai
     * @return list<string>
     */
    public static function changes(array $before, array $after, array $labels): array
    {
        $changes = [];

        foreach ($labels as $key => $label) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;

            if ($old === $new) {
                continue;
            }

            $changes[] = $label instanceof Closure
                ? $label($new)
                : $label.': '.self::text($old).' → '.self::text($new);
        }

        return $changes;
    }

    private static function text(string|bool|null $value): string
    {
        return match (true) {
            $value === null, $value === '' => '—',
            is_bool($value) => $value ? 'ya' : 'tidak',
            default => $value,
        };
    }
}
