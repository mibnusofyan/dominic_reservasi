<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\Slider;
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
 * Slider beranda hotel aktif (matriks fitur E-15): tambah, ubah, urutan, dan hapus; sistem lama hanya bisa mengubah.
 * Setiap slider punya satu gambar dan judul serta deskripsi dua bahasa. Hak aksesnya permission hotels.manage.
 */
final class SliderController extends Controller
{
    public const string COLLECTION = 'image';

    public const int MAX_SLIDERS = 10;

    public const int MAX_TITLE = 100;

    public const int MAX_DESCRIPTION = 255;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function create(Request $request): View|RedirectResponse
    {
        if ($this->full($this->hotel($request))) {
            return $this->toList()->with('error', self::fullMessage());
        }

        return view('admin.sliders.form', ['slider' => new Slider, 'image' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        if ($this->full($hotel)) {
            return $this->toList()->with('error', self::fullMessage());
        }

        $data = $this->validated($request, imageRequired: true);
        $slider = Slider::query()->create([
            'hotel_id' => $hotel->id,
            'title' => HomeContentController::texts($data['title'] ?? []),
            'description' => HomeContentController::texts($data['description'] ?? []),
            'sort_order' => SortOrder::next(Slider::query()->where('hotel_id', $hotel->id)),
        ]);
        $slider->addMedia($this->image($request))->toMediaCollection(self::COLLECTION);

        return $this->toList()->with('status', 'Slider ditambahkan.');
    }

    public function edit(Request $request, int $slider): View
    {
        $model = $this->slider($request, $slider);

        return view('admin.sliders.form', ['slider' => $model, 'image' => Gallery::images($model, self::COLLECTION)->first()]);
    }

    /**
     * Mengubah teks slider, dan menggantinya dengan gambar baru bila ada yang diunggah.
     */
    public function update(Request $request, int $slider): RedirectResponse
    {
        $model = $this->slider($request, $slider);
        $data = $this->validated($request, imageRequired: false);

        $model->update([
            'title' => HomeContentController::texts($data['title'] ?? []),
            'description' => HomeContentController::texts($data['description'] ?? []),
        ]);

        if ($request->hasFile('image')) {
            $new = $model->addMedia($this->image($request))->toMediaCollection(self::COLLECTION);
            foreach (Gallery::images($model, self::COLLECTION) as $old) {
                if (! $old->is($new)) {
                    Gallery::delete($old);
                }
            }
        }

        return redirect()->route('admin.sliders.edit', ['slider' => $model->id])->with('status', 'Slider disimpan.');
    }

    public function move(Request $request, int $slider): RedirectResponse
    {
        $model = $this->slider($request, $slider);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        SortOrder::move(Slider::query()->where('hotel_id', $model->hotel_id), $model, $data['direction'] === 'up' ? -1 : 1);

        return $this->toList();
    }

    /**
     * Menghapus slider beserta gambarnya (berkas asli dan ukuran turunannya ikut terhapus).
     */
    public function destroy(Request $request, int $slider): RedirectResponse
    {
        $this->slider($request, $slider)->delete();

        return $this->toList()->with('status', 'Slider dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $imageRequired): array
    {
        $rules = ['image' => [$imageRequired ? 'required' : 'nullable', ...Gallery::fileRules()]];
        $attributes = ['image' => 'gambar'];
        foreach (HomeContentController::LOCALES as $locale => $language) {
            $rules['title.'.$locale] = ['nullable', 'string', 'max:'.self::MAX_TITLE];
            $rules['description.'.$locale] = ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION];
            $attributes['title.'.$locale] = 'judul ('.$language.')';
            $attributes['description.'.$locale] = 'deskripsi ('.$language.')';
        }

        return $request->validate($rules, ['image.required' => 'Pilih gambar slider.', ...Gallery::fileMessages('image')], $attributes);
    }

    private function image(Request $request): UploadedFile
    {
        $file = $request->file('image');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }

    private function full(Hotel $hotel): bool
    {
        return Slider::query()->where('hotel_id', $hotel->id)->count() >= self::MAX_SLIDERS;
    }

    private static function fullMessage(): string
    {
        return 'Sudah ada '.self::MAX_SLIDERS.' slider, batas paling banyak. Hapus slider lama dulu sebelum menambah.';
    }

    private function toList(): RedirectResponse
    {
        return redirect()->to(route('admin.home-content.edit').'#slider');
    }

    private function slider(Request $request, int $id): Slider
    {
        return Slider::query()->where('hotel_id', $this->hotel($request)->id)->findOrFail($id);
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
