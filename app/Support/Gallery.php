<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Gambar sebuah model di satu koleksi media (kamar sekarang, konten hotel nanti): unggah, ubah urutan, dan hapus.
 * Urutan koleksi adalah urutan tampil, dan gambar pertama menjadi sampul. Ukuran kecil dan besarnya dibuat lewat
 * antrean (HasImages); selama belum jadi, situs memakai gambar aslinya.
 */
final class Gallery
{
    public const int MAX_IMAGES = 10;

    public const int MAX_KILOBYTES = 5 * 1024;

    /** Sisi terpanjang. GD memakai sekitar 4 byte per piksel saat membuat ukuran turunan: 5000 × 5000 ≈ 100 MB. */
    public const int MAX_SIDE = 5000;

    public const array MIMES = ['jpeg', 'png', 'webp'];

    /**
     * Gambar di koleksi itu, menurut urutan tampil.
     *
     * @param  HasMedia&Model  $model
     * @return Collection<int, Media>
     */
    public static function images(HasMedia $model, string $collection): Collection
    {
        return self::query($model, $collection)->get();
    }

    /**
     * Aturan validasi unggahan untuk isian "images", dengan sisa tempat di koleksi itu.
     *
     * @param  HasMedia&Model  $model
     * @param  int  $limit  jumlah gambar paling banyak di koleksi itu
     * @return array<string, list<string>>
     */
    public static function rules(HasMedia $model, string $collection, int $limit = self::MAX_IMAGES): array
    {
        return [
            'images' => ['required', 'array', 'min:1', 'max:'.self::spaceLeft($model, $collection, $limit)],
            'images.*' => self::fileRules(),
        ];
    }

    /**
     * Aturan untuk satu berkas gambar, juga untuk isian satu gambar seperti gambar slider.
     *
     * @return list<string>
     */
    public static function fileRules(): array
    {
        return ['file', 'image', 'mimes:'.implode(',', self::MIMES), 'max:'.self::MAX_KILOBYTES,
            'dimensions:max_width='.self::MAX_SIDE.',max_height='.self::MAX_SIDE];
    }

    /**
     * Pesan validasi unggahan dalam bahasa staf.
     *
     * @param  HasMedia&Model  $model
     * @return array<string, string>
     */
    public static function messages(HasMedia $model, string $collection, int $limit = self::MAX_IMAGES): array
    {
        $count = self::query($model, $collection)->count();

        return [
            'images.required' => 'Pilih paling sedikit satu gambar.',
            'images.max' => 'Paling banyak '.$limit.' gambar; sekarang sudah ada '.$count.', jadi tambahkan paling banyak :max gambar lagi.',
            'images.*.required' => 'Pilih paling sedikit satu gambar.',
            ...self::fileMessages('images.*'),
        ];
    }

    /**
     * Pesan validasi untuk satu berkas gambar di isian $field.
     *
     * @return array<string, string>
     */
    public static function fileMessages(string $field): array
    {
        return [
            $field.'.uploaded' => 'Gambar gagal diunggah. Ukurannya mungkin melebihi batas server.',
            $field.'.image' => 'Berkas itu bukan gambar.',
            $field.'.mimes' => 'Gambar harus berformat JPEG, PNG, atau WebP.',
            $field.'.max' => 'Setiap gambar paling besar '.(self::MAX_KILOBYTES / 1024).' MB.',
            $field.'.dimensions' => 'Setiap gambar paling besar '.self::MAX_SIDE.' × '.self::MAX_SIDE.' piksel.',
        ];
    }

    /**
     * Jumlah gambar yang masih bisa ditambahkan ke koleksi itu.
     *
     * @param  HasMedia&Model  $model
     */
    public static function spaceLeft(HasMedia $model, string $collection, int $limit = self::MAX_IMAGES): int
    {
        return max(0, $limit - self::query($model, $collection)->count());
    }

    /**
     * Menambahkan gambar di akhir urutan.
     *
     * @param  HasMedia&Model  $model
     * @param  list<UploadedFile>  $files
     */
    public static function add(HasMedia $model, string $collection, array $files): int
    {
        foreach ($files as $file) {
            $model->addMedia($file)->toMediaCollection($collection);
        }

        return count($files);
    }

    /**
     * Gambar milik model dan koleksi itu; selain itu 404.
     *
     * @param  HasMedia&Model  $model
     */
    public static function find(HasMedia $model, string $collection, int $id): Media
    {
        return self::query($model, $collection)->whereKey($id)->firstOrFail();
    }

    /**
     * Memindahkan satu gambar satu langkah ke atas (-1) atau ke bawah (1). Urutan koleksi ditulis ulang 1..n.
     *
     * @param  HasMedia&Model  $model
     * @return bool false bila gambar sudah paling atas atau paling bawah
     */
    public static function move(HasMedia $model, string $collection, Media $media, int $step): bool
    {
        return DB::transaction(function () use ($model, $collection, $media, $step): bool {
            $ids = self::query($model, $collection)->lockForUpdate()->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
            $from = array_search((int) $media->getKey(), $ids, true);
            if (! is_int($from)) {
                return false;
            }

            $to = $from + $step;
            if ($to < 0 || $to >= count($ids)) {
                return false;
            }

            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            Media::setNewOrder($ids);

            return true;
        });
    }

    /**
     * Menghapus gambar beserta berkas asli dan ukuran turunannya.
     */
    public static function delete(Media $media): void
    {
        $media->delete();
    }

    /**
     * Mengganti gambar tunggal sebuah koleksi, seperti gambar slider atau fasilitas: gambar baru ditambahkan dulu, lalu
     * gambar lama dihapus beserta berkasnya.
     *
     * @param  HasMedia&Model  $model
     */
    public static function replace(HasMedia $model, string $collection, UploadedFile $file): Media
    {
        $new = $model->addMedia($file)->toMediaCollection($collection);
        foreach (self::images($model, $collection) as $old) {
            if (! $old->is($new)) {
                self::delete($old);
            }
        }

        return $new;
    }

    /**
     * Menghapus semua gambar sebuah koleksi beserta berkasnya.
     *
     * @param  HasMedia&Model  $model
     */
    public static function clear(HasMedia $model, string $collection): void
    {
        foreach (self::images($model, $collection) as $media) {
            self::delete($media);
        }
    }

    /**
     * @param  HasMedia&Model  $model
     * @return Builder<Media>
     */
    private static function query(HasMedia $model, string $collection): Builder
    {
        return Media::query()
            ->where('model_type', $model->getMorphClass())
            ->where('model_id', $model->getKey())
            ->where('collection_name', $collection)
            ->orderBy('order_column')
            ->orderBy('id');
    }
}
