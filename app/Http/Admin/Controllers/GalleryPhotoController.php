<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Gallery;
use App\Support\SortOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Foto galeri hotel aktif (matriks fitur E-16, A-06): unggah banyak foto ke satu kategori, ubah judul dan deskripsi,
 * ganti gambar, pindah kategori, urutan, dan hapus. Setiap foto adalah satu GalleryItem dengan satu gambar. Hak aksesnya
 * permission gallery.manage (routes/admin.php).
 */
final class GalleryPhotoController extends Controller
{
    public const string COLLECTION = 'image';

    public const int MAX_PER_UPLOAD = 10;

    public const int MAX_PER_CATEGORY = 60;

    public const int MAX_TITLE = 100;

    public const int MAX_DESCRIPTION = 1000;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    /**
     * Mengunggah foto ke akhir urutan kategori itu. Judulnya diambil dari nama berkas dan bisa diubah sesudahnya.
     */
    public function store(Request $request, int $category): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $model = GalleryCategory::query()->where('hotel_id', $hotel->id)->findOrFail($category);
        $space = max(0, self::MAX_PER_CATEGORY - GalleryItem::query()->where('gallery_category_id', $model->id)->count());

        if ($space === 0) {
            return $this->toCategory($model->id)->with('error', 'Kategori ini sudah berisi '.self::MAX_PER_CATEGORY.' foto, batas paling banyak. Buat subkategori atau hapus foto lama dulu.');
        }

        $limit = min(self::MAX_PER_UPLOAD, $space);
        $request->validateWithBag('images', [
            'images' => ['required', 'array', 'min:1', 'max:'.$limit],
            'images.*' => Gallery::fileRules(),
        ], [
            'images.required' => 'Pilih paling sedikit satu foto.',
            'images.max' => $limit < self::MAX_PER_UPLOAD
                ? 'Kategori ini tinggal punya tempat untuk :max foto (paling banyak '.self::MAX_PER_CATEGORY.' per kategori).'
                : 'Paling banyak :max foto sekali unggah.',
            ...Gallery::fileMessages('images.*'),
        ]);

        /** @var list<UploadedFile> $files */
        $files = array_values((array) $request->file('images'));
        foreach ($files as $file) {
            $photo = GalleryItem::query()->create([
                'hotel_id' => $hotel->id,
                'gallery_category_id' => $model->id,
                'title' => self::titleFrom($file),
                'sort_order' => SortOrder::next(GalleryItem::query()->where('gallery_category_id', $model->id)),
            ]);
            $photo->addMedia($file)->toMediaCollection(self::COLLECTION);
        }

        return $this->toCategory($model->id)->with('status', count($files).' foto ditambahkan. Judulnya diambil dari nama berkas; ubah bila perlu.');
    }

    public function edit(Request $request, int $photo): View
    {
        $hotel = $this->hotel($request);
        $model = $this->photo($hotel, $photo);

        return view('admin.gallery.photo', [
            'photo' => $model->load('category'),
            'image' => Gallery::images($model, self::COLLECTION)->first(),
            'categories' => GalleryCategory::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->get(['id', 'parent_id', 'name']),
        ]);
    }

    /**
     * Mengubah judul dan deskripsi, memindahkan ke kategori lain (ke akhir urutannya), dan mengganti gambar bila ada
     * yang diunggah.
     */
    public function update(Request $request, int $photo): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $model = $this->photo($hotel, $photo);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:'.self::MAX_TITLE],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION],
            'gallery_category_id' => ['required', 'integer', Rule::exists('gallery_categories', 'id')->where('hotel_id', $hotel->id)],
            'image' => ['nullable', ...Gallery::fileRules()],
        ], [
            'gallery_category_id.exists' => 'Pilih kategori galeri milik hotel ini.',
            ...Gallery::fileMessages('image'),
        ], ['title' => 'judul', 'description' => 'deskripsi', 'gallery_category_id' => 'kategori', 'image' => 'gambar']);

        $categoryId = (int) $data['gallery_category_id'];
        $attributes = ['title' => $data['title'], 'description' => $data['description'] ?? null];
        if ($categoryId !== $model->gallery_category_id) {
            $attributes['gallery_category_id'] = $categoryId;
            $attributes['sort_order'] = SortOrder::next(GalleryItem::query()->where('gallery_category_id', $categoryId));
        }
        $model->update($attributes);

        $image = $request->file('image');
        if ($image instanceof UploadedFile) {
            Gallery::replace($model, self::COLLECTION, $image);
        }

        return redirect()->route('admin.gallery.photos.edit', ['photo' => $model->id])->with('status', 'Foto disimpan.');
    }

    public function move(Request $request, int $photo): RedirectResponse
    {
        $model = $this->photo($this->hotel($request), $photo);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        SortOrder::move(GalleryItem::query()->where('gallery_category_id', $model->gallery_category_id), $model, $data['direction'] === 'up' ? -1 : 1);

        return $this->toCategory($model->gallery_category_id);
    }

    /**
     * Menghapus foto beserta gambarnya (berkas asli dan ukuran turunannya ikut terhapus).
     */
    public function destroy(Request $request, int $photo): RedirectResponse
    {
        $model = $this->photo($this->hotel($request), $photo);
        $model->delete();

        return $this->toCategory($model->gallery_category_id)->with('status', 'Foto dihapus.');
    }

    /**
     * Judul awal dari nama berkas, misalnya "kolam-renang_malam.jpg" menjadi "Kolam renang malam".
     */
    public static function titleFrom(UploadedFile $file): string
    {
        $name = trim((string) preg_replace('/[\s_-]+/u', ' ', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)));

        return $name === '' ? 'Foto' : mb_substr(mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1), 0, self::MAX_TITLE);
    }

    private function toCategory(int $category): RedirectResponse
    {
        return redirect()->to(route('admin.gallery.categories.show', ['category' => $category]).'#foto');
    }

    private function photo(Hotel $hotel, int $id): GalleryItem
    {
        return GalleryItem::query()->where('hotel_id', $hotel->id)->findOrFail($id);
    }

    private function hotel(Request $request): Hotel
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $hotel = $this->activeHotel->for($staff);

        abort_if($hotel === null, 403, 'Akun Anda belum ditugaskan ke hotel mana pun.');

        return $hotel;
    }
}
