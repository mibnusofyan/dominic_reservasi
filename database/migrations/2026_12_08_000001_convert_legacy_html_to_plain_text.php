<?php

declare(strict_types=1);

use App\Support\PlainText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Teks yang diimpor dari editor sistem lama masih berisi tag HTML (<p>, <br>) yang tampil mentah di form panel admin
 * (temuan uji coba UAT 7 Desember 2026). Teks itu dijadikan teks biasa dengan cara yang sama dengan legacy:import
 * (PlainText::fromLegacyHtml): baris dan paragraf tetap ada, sedangkan teks tanpa tag tidak berubah sama sekali.
 * Hasilnya tidak bertag lagi, jadi migrasi ini aman dijalankan ulang. Waktu ubah dan log aktivitas tidak disentuh,
 * karena isinya tidak berubah bagi tamu: situs memang sudah menampilkan teks itu sebagai teks biasa.
 *
 * Tidak bisa dibatalkan: HTML aslinya tidak disimpan, tetapi masih ada di database sistem lama.
 */
return new class extends Migration
{
    /** Kolom teks impor yang tampil di form panel admin. */
    private const array COLUMNS = [
        'rooms' => 'description',
        'facilities' => 'description',
        'packages' => 'description',
        'promos' => 'description',
        'gallery_items' => 'description',
        'events' => 'content',
        'hotels' => 'description',
    ];

    /** Kolom JSON dua bahasa, {"id": "...", "en": "..."}. */
    private const array TRANSLATED = [
        'hotel_contents' => 'overview_description',
        'sliders' => 'description',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            DB::table($table)->where($column, 'like', '%<%')->select(['id', $column])
                ->chunkById(200, function (Collection $rows) use ($table, $column): void {
                    foreach ($rows as $row) {
                        $value = $row->{$column};
                        $plain = PlainText::fromLegacyHtml(is_string($value) ? $value : null);

                        if (is_string($value) && $plain !== $value) {
                            DB::table($table)->where('id', $row->id)->update([$column => $plain]);
                        }
                    }
                });
        }

        foreach (self::TRANSLATED as $table => $column) {
            DB::table($table)->whereNotNull($column)->select(['id', $column])
                ->chunkById(200, function (Collection $rows) use ($table, $column): void {
                    foreach ($rows as $row) {
                        $values = json_decode((string) $row->{$column}, true);

                        if (! is_array($values)) {
                            continue;
                        }

                        $changed = false;

                        foreach ($values as $locale => $value) {
                            $plain = is_string($value) ? PlainText::fromLegacyHtml($value) : $value;

                            if ($plain === $value) {
                                continue;
                            }

                            $changed = true;

                            // Terjemahan yang kosong tidak disimpan, sama seperti saat impor.
                            if ($plain === null) {
                                unset($values[$locale]);
                            } else {
                                $values[$locale] = $plain;
                            }
                        }

                        if ($changed) {
                            DB::table($table)->where('id', $row->id)->update([
                                $column => $values === [] ? null : json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            ]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // HTML aslinya tidak disimpan. Teks biasa tetap tampil benar di situs dan panel.
    }
};
