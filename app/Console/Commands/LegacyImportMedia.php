<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalog\Event;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Hotel\Slider;
use App\Domain\LegacyImport\LegacyUpload;
use App\Domain\Staff\Staff;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Throwable;

/**
 * Memindahkan berkas gambar sistem lama ke pustaka media.
 *
 * Dijalankan setelah legacy:import, karena gambar ditempelkan ke baris yang sudah diimpor.
 * Boleh dijalankan berulang: gambar yang sudah dipindahkan dikenali dari nama berkas lamanya
 * dan tidak disalin lagi. Berkas asli tidak diubah dan tidak dihapus.
 */
final class LegacyImportMedia extends Command
{
    protected $signature = 'legacy:import-media
        {source : Folder "public" milik sistem lama, yang berisi folder assets}';

    protected $description = 'Menyalin gambar sistem lama ke pustaka media. Boleh dijalankan berulang.';

    /**
     * Sumber gambar: tabel lama, kolom kunci, kolom nama berkas, model tujuan, kolom pencarian
     * di model, nama koleksi, dan folder tempat berkas dicari (berurutan).
     *
     * Sistem lama menyimpan sebagian gambar hanya di folder "thumbnail", jadi kedua folder dicoba.
     *
     * Logo juga dicari di folder ikon, setelah folder hotel. Sistem lama menyimpan nama logo sebagai nama
     * gambar landing setiap kali landing tidak diganti, jadi unggahan landing berikutnya menghapus berkas logo
     * dari folder hotel. Berkas yang sama, yang diunggah sebagai ikon dalam simpanan yang sama, tetap ada
     * di folder ikon.
     *
     * @var list<array{string, string, list<string>, class-string<Model&HasMedia>, string, string, list<string>}>
     */
    private const array SOURCES = [
        ['hotel', 'id', ['logo'], Hotel::class, 'id', 'logo', ['assets/images/menu/hotel', 'assets/thumbnail/menu/hotel', 'assets/images/menu/icon', 'assets/thumbnail/menu/icon']],
        ['hotel', 'id', ['icon'], Hotel::class, 'id', 'icon', ['assets/images/menu/icon', 'assets/thumbnail/menu/icon']],
        ['hotel', 'id', ['images_landing'], Hotel::class, 'id', 'landing', ['assets/images/menu/hotel', 'assets/thumbnail/menu/hotel']],
        ['overview', 'hotel_id', ['image_1', 'image_2'], HotelContent::class, 'hotel_id', 'overview', ['assets/thumbnail/overview']],
        ['slider_home', 'id', ['image'], Slider::class, 'id', 'image', ['assets/thumbnail/slider']],
        ['room_img', 'id_room', ['link'], Room::class, 'id', 'images', ['assets/thumbnail/menu/room', 'assets/images/menu/room']],
        ['fasilitas', 'id', ['img'], Facility::class, 'id', 'image', ['assets/images/menu/facilities', 'assets/thumbnail/menu/facilities']],
        ['gallery', 'id', ['img'], GalleryItem::class, 'id', 'image', ['assets/images/menu/gallery', 'assets/thumbnail/menu/gallery']],
        ['paket', 'id', ['img'], Package::class, 'id', 'image', ['assets/images/menu/paket', 'assets/thumbnail/menu/paket']],
        ['promo', 'id', ['img'], Promo::class, 'id', 'image', ['assets/images/menu/promo', 'assets/thumbnail/menu/promo']],
        ['event', 'id_event', ['img'], Event::class, 'id', 'image', ['assets/images/menu/news', 'assets/thumbnail/menu/news']],
        ['petugas', 'id', ['photo'], Staff::class, 'id', 'photo', ['assets/images/menu/staff', 'assets/thumbnail/menu/staff']],
    ];

    /** @var array<string, array{copied: int, existing: int, missing: int, rejected: int, no_owner: int}> */
    private array $counts = [];

    /** @var list<string> */
    private array $missing = [];

    /** @var list<string> */
    private array $rejected = [];

    public function handle(): int
    {
        $source = rtrim((string) $this->argument('source'), '/\\');

        if (! File::isDirectory($source.'/assets')) {
            $this->error("Folder {$source} tidak berisi folder assets. Arahkan ke folder \"public\" sistem lama.");

            return self::FAILURE;
        }

        foreach (self::SOURCES as [$table, $key, $columns, $model, $lookup, $collection, $folders]) {
            if (! Schema::connection('legacy')->hasTable($table)) {
                $this->warn("Tabel lama {$table} tidak ada; dilewati.");

                continue;
            }

            foreach ($columns as $column) {
                $this->importColumn($source, $table, $key, $column, $model, $lookup, $collection, $folders);
            }
        }

        $this->table(['Koleksi', 'Disalin', 'Sudah ada', 'Berkas tidak ditemukan', 'Ditolak', 'Baris pemilik tidak ada'], array_map(
            static fn (string $name, array $count): array => [$name, $count['copied'], $count['existing'], $count['missing'], $count['rejected'], $count['no_owner']],
            array_keys($this->counts),
            $this->counts,
        ));

        $path = $this->writeReport();
        $this->line("Laporan lengkap, termasuk daftar berkas yang tidak ditemukan dan yang ditolak: {$path}");

        return self::SUCCESS;
    }

    /**
     * @param  class-string<Model&HasMedia>  $model
     * @param  list<string>  $folders
     */
    private function importColumn(string $source, string $table, string $key, string $column, string $model, string $lookup, string $collection, array $folders): void
    {
        $name = class_basename($model).'.'.$collection;
        $this->counts[$name] ??= ['copied' => 0, 'existing' => 0, 'missing' => 0, 'rejected' => 0, 'no_owner' => 0];

        $rows = DB::connection('legacy')->table($table)
            ->whereNotNull($column)->where($column, '!=', '')
            ->orderBy($key)
            ->get([$key, $column]);

        foreach ($rows as $row) {
            $file = trim((string) $row->{$column});
            $query = $model::query();

            // Kamar yang sudah dihapus lunak tetap boleh menerima gambarnya.
            if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
                $query->withoutGlobalScopes();
            }

            /** @var (Model&HasMedia)|null $owner */
            $owner = $query->where($lookup, $row->{$key})->first();

            if ($owner === null) {
                $this->counts[$name]['no_owner']++;

                continue;
            }

            if ($owner->getMedia($collection)->contains(static fn ($media): bool => $media->getCustomProperty('legacy_file') === $file)) {
                $this->counts[$name]['existing']++;

                continue;
            }

            // Unggahan sistem lama tidak divalidasi (TL-10): nama yang bisa dijalankan sebagai skrip ditolak.
            if (LegacyUpload::hasExecutableName($file)) {
                $this->reject($name, "{$table}.{$column}: {$file} (nama berkas berekstensi yang bisa dijalankan)");

                continue;
            }

            $path = $this->locate($source, $folders, $file);

            if ($path === null) {
                $this->counts[$name]['missing']++;
                $this->missing[] = "{$table}.{$column}: {$file}";

                continue;
            }

            if (! LegacyUpload::isImage($path)) {
                $this->reject($name, "{$table}.{$column}: {$file} (isinya bukan gambar)");

                continue;
            }

            try {
                $owner->addMedia($path)
                    ->preservingOriginal()
                    ->withCustomProperties(['legacy_file' => $file])
                    ->toMediaCollection($collection);

                $this->counts[$name]['copied']++;
            } catch (Throwable $exception) {
                $this->reject($name, "{$table}.{$column}: {$file} (".$exception::class.')');
            }
        }
    }

    /**
     * Mencari berkas di folder-folder yang mungkin. Nama berkas yang mencoba keluar dari folder ditolak.
     *
     * @param  list<string>  $folders
     */
    private function locate(string $source, array $folders, string $file): ?string
    {
        if ($file === '' || str_contains($file, '..')) {
            return null;
        }

        foreach ($folders as $folder) {
            $path = $source.'/'.$folder.'/'.$file;

            if (File::isFile($path)) {
                return $path;
            }
        }

        return null;
    }

    private function reject(string $name, string $entry): void
    {
        $this->counts[$name]['rejected']++;
        $this->rejected[] = $entry;
    }

    /**
     * Laporan ditulis lewat disk local (storage/app/private), sama seperti laporan legacy:import.
     */
    private function writeReport(): string
    {
        $disk = Storage::disk('local');
        $file = 'legacy-import/gambar-'.now()->format('Ymd-His').'.json';

        $disk->put($file, (string) json_encode([
            'ran_at' => now()->toIso8601String(),
            'counts' => $this->counts,
            'missing' => $this->missing,
            'rejected' => $this->rejected,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $disk->path($file);
    }
}
