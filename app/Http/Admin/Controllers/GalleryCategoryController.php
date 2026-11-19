<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\SortOrder;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kategori galeri hotel aktif (matriks fitur E-16, A-06): kategori utama dan subkategori, dua tingkat seperti di situs.
 * Foto di dalamnya dikelola GalleryPhotoController. Hak aksesnya permission gallery.manage (routes/admin.php).
 */
final class GalleryCategoryController extends Controller
{
    public const int MAX_NAME = 100;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function index(Request $request): View
    {
        $categories = GalleryCategory::query()
            ->where('hotel_id', $this->hotel($request)->id)
            ->withCount('items')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin.gallery.index', [
            'main' => $categories->whereNull('parent_id')->values(),
            'children' => $categories->whereNotNull('parent_id')->groupBy('parent_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $data = $request->validateWithBag('create', $this->rules($hotel, null), self::messages());
        $parentId = self::parentId($data);

        $category = GalleryCategory::query()->create([
            'hotel_id' => $hotel->id,
            'parent_id' => $parentId,
            'name' => $data['name'],
            'sort_order' => SortOrder::next($this->siblings($hotel, $parentId)),
        ]);

        return redirect()->route('admin.gallery.categories.show', ['category' => $category->id])
            ->with('status', 'Kategori "'.$category->name.'" ditambahkan. Unggah fotonya di bawah.');
    }

    public function show(Request $request, int $category): View
    {
        $hotel = $this->hotel($request);
        $model = $this->category($hotel, $category);

        return view('admin.gallery.category', [
            'category' => $model->load('parent'),
            'photos' => GalleryItem::query()->where('gallery_category_id', $model->id)->with('media')->orderBy('sort_order')->orderBy('id')->get(),
            'subcategories' => GalleryCategory::query()->where('parent_id', $model->id)->withCount('items')->orderBy('sort_order')->orderBy('id')->get(),
            'parents' => GalleryCategory::query()->where('hotel_id', $hotel->id)->whereNull('parent_id')->whereKeyNot($model->id)
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'name']),
        ]);
    }

    /**
     * Mengganti nama, dan memindahkan subkategori ke kategori utama lain atau menjadikannya kategori utama. Kategori
     * yang pindah induk ditaruh di akhir urutan saudara barunya.
     */
    public function update(Request $request, int $category): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $model = $this->category($hotel, $category);
        $data = $request->validate($this->rules($hotel, $model), self::messages());
        $parentId = self::parentId($data);

        $attributes = ['name' => $data['name']];
        if ($parentId !== $model->parent_id) {
            $attributes['parent_id'] = $parentId;
            $attributes['sort_order'] = SortOrder::next($this->siblings($hotel, $parentId));
        }
        $model->update($attributes);

        return redirect()->route('admin.gallery.categories.show', ['category' => $model->id])->with('status', 'Kategori disimpan.');
    }

    public function move(Request $request, int $category): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $model = $this->category($hotel, $category);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        SortOrder::move($this->siblings($hotel, $model->parent_id), $model, $data['direction'] === 'up' ? -1 : 1);

        return redirect()->route('admin.gallery.index');
    }

    /**
     * Menghapus kategori yang kosong. Di basis data, menghapus kategori ikut menghapus foto dan subkategorinya, jadi
     * kategori yang masih berisi tidak bisa dihapus dari sini.
     */
    public function destroy(Request $request, int $category): RedirectResponse
    {
        $model = $this->category($this->hotel($request), $category);
        $photos = GalleryItem::query()->where('gallery_category_id', $model->id)->count();
        $subcategories = GalleryCategory::query()->where('parent_id', $model->id)->count();

        if ($photos > 0 || $subcategories > 0) {
            return redirect()->route('admin.gallery.categories.show', ['category' => $model->id])
                ->with('error', 'Kategori ini masih berisi '.$photos.' foto dan '.$subcategories.' subkategori. Pindahkan atau hapus isinya dulu.');
        }

        $model->delete();

        return redirect()->route('admin.gallery.index')->with('status', 'Kategori "'.$model->name.'" dihapus.');
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(Hotel $hotel, ?GalleryCategory $category): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::MAX_NAME],
            'parent_id' => [
                'nullable',
                'integer',
                // Hanya kategori utama hotel ini yang bisa menjadi induk, jadi galeri tetap dua tingkat.
                Rule::exists('gallery_categories', 'id')->where('hotel_id', $hotel->id)->whereNull('parent_id'),
                Rule::notIn($category !== null ? [$category->id] : []),
                function (string $attribute, mixed $value, Closure $fail) use ($category): void {
                    if ($category !== null && $value !== null && GalleryCategory::query()->where('parent_id', $category->id)->exists()) {
                        $fail('Kategori yang punya subkategori tidak bisa dijadikan subkategori.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function messages(): array
    {
        return [
            'parent_id.exists' => 'Pilih kategori utama milik hotel ini.',
            'parent_id.not_in' => 'Kategori tidak bisa menjadi subkategori dirinya sendiri.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function parentId(array $data): ?int
    {
        $value = $data['parent_id'] ?? null;

        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * Kategori sekelompok: kategori utama hotel itu, atau subkategori satu kategori utama.
     *
     * @return Builder<GalleryCategory>
     */
    private function siblings(Hotel $hotel, ?int $parentId): Builder
    {
        $query = GalleryCategory::query()->where('hotel_id', $hotel->id);

        return $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
    }

    private function category(Hotel $hotel, int $id): GalleryCategory
    {
        return GalleryCategory::query()->where('hotel_id', $hotel->id)->findOrFail($id);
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
