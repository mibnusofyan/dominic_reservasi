<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\CatalogItem;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Gallery;
use App\Support\SortOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Fasilitas, paket, dan promo hotel aktif (matriks fitur E-16): daftar menurut urutan tampil, tambah, ubah, urutan, dan
 * hapus. Ketiganya punya isian yang sama (CatalogItem), jadi satu controller ini dipakai bersama; turunannya hanya
 * menentukan modelnya, nama route-nya, dan sebutannya. Hak aksesnya permission per modul (routes/admin.php).
 */
abstract class CatalogItemController extends Controller
{
    public const string COLLECTION = 'image';

    public const int MAX_NAME = 100;

    public const int MAX_DESCRIPTION = 2000;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    /**
     * Baris modul ini.
     *
     * @return Builder<covariant CatalogItem>
     */
    abstract protected function items(): Builder;

    /**
     * Awalan nama route admin modul ini, misalnya "facilities".
     */
    abstract protected function routeName(): string;

    /**
     * Sebutan modul ini untuk staf.
     *
     * @return array{plural: string, singular: string}
     */
    abstract protected function labels(): array;

    public function index(Request $request): View
    {
        $items = $this->items()->where('hotel_id', $this->hotel($request)->id)->with('media')->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.catalog-items.index', ['items' => $items, ...$this->shared()]);
    }

    public function create(Request $request): View
    {
        $this->hotel($request);

        return view('admin.catalog-items.form', ['item' => $this->items()->getModel()->newInstance(), 'image' => null, ...$this->shared()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $data = $this->validated($request);

        $item = $this->items()->create([
            'hotel_id' => $hotel->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'sort_order' => SortOrder::next($this->items()->where('hotel_id', $hotel->id)),
        ]);
        $image = $request->file('image');
        if ($image instanceof UploadedFile) {
            $item->addMedia($image)->toMediaCollection(self::COLLECTION);
        }

        return redirect()->route('admin.'.$this->routeName().'.index')->with('status', ucfirst($this->labels()['singular']).' ditambahkan.');
    }

    public function edit(Request $request, int $item): View
    {
        $model = $this->item($request, $item);

        return view('admin.catalog-items.form', ['item' => $model, 'image' => Gallery::images($model, self::COLLECTION)->first(), ...$this->shared()]);
    }

    /**
     * Mengubah nama dan deskripsi, mengganti gambar bila ada yang diunggah, atau menghapusnya bila diminta.
     */
    public function update(Request $request, int $item): RedirectResponse
    {
        $model = $this->item($request, $item);
        $data = $this->validated($request);

        $model->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);

        $image = $request->file('image');
        if ($image instanceof UploadedFile) {
            Gallery::replace($model, self::COLLECTION, $image);
        } elseif ($request->boolean('remove_image')) {
            Gallery::clear($model, self::COLLECTION);
        }

        return redirect()->route('admin.'.$this->routeName().'.edit', ['item' => $model->id])->with('status', ucfirst($this->labels()['singular']).' disimpan.');
    }

    public function move(Request $request, int $item): RedirectResponse
    {
        $model = $this->item($request, $item);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        SortOrder::move($this->items()->where('hotel_id', $model->hotel_id), $model, $data['direction'] === 'up' ? -1 : 1);

        return redirect()->route('admin.'.$this->routeName().'.index');
    }

    /**
     * Menghapus beserta gambarnya (berkas asli dan ukuran turunannya ikut terhapus).
     */
    public function destroy(Request $request, int $item): RedirectResponse
    {
        $this->item($request, $item)->delete();

        return redirect()->route('admin.'.$this->routeName().'.index')->with('status', ucfirst($this->labels()['singular']).' dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:'.self::MAX_NAME],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION],
            'image' => ['nullable', ...Gallery::fileRules()],
        ], Gallery::fileMessages('image'), ['image' => 'gambar']);
    }

    /**
     * Data yang dipakai bersama tampilan daftar dan formulir.
     *
     * @return array{route: string, labels: array{plural: string, singular: string}}
     */
    private function shared(): array
    {
        return ['route' => $this->routeName(), 'labels' => $this->labels()];
    }

    private function item(Request $request, int $id): CatalogItem
    {
        return $this->items()->where('hotel_id', $this->hotel($request)->id)->findOrFail($id);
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
