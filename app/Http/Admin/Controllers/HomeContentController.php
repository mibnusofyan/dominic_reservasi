<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Hotel\Slider;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Gallery;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Konten beranda hotel aktif (matriks fitur E-15): daftar slider, teks overview dua bahasa, gambar overview, dan judul
 * bagian beranda. Slider sendiri diubah di SliderController. Hak aksesnya permission hotels.manage, seperti hak "akses
 * hotel" sistem lama yang melindungi slider, overview, dan konten beranda.
 */
final class HomeContentController extends Controller
{
    /** Bahasa situs, dengan nama bahasanya untuk staf. */
    public const array LOCALES = ['id' => 'Indonesia', 'en' => 'Inggris'];

    /** Bagian beranda yang judulnya bisa diatur hotel (lang/{locale}/site.php, home.sections). */
    public const array SECTIONS = ['gallery', 'favorite', 'awesome', 'news', 'review'];

    public const string COLLECTION = 'overview';

    /** Beranda menampilkan dua gambar overview pertama. */
    public const int OVERVIEW_IMAGES = 2;

    public const int MAX_TITLE = 150;

    public const int MAX_DESCRIPTION = 5000;

    public const int MAX_SECTION_TITLE = 80;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function edit(Request $request): View
    {
        $hotel = $this->hotel($request);
        $content = HotelContent::query()->where('hotel_id', $hotel->id)->first();

        return view('admin.home-content.edit', [
            'content' => $content ?? new HotelContent,
            'sliders' => Slider::query()->where('hotel_id', $hotel->id)->with('media')->orderBy('sort_order')->orderBy('id')->get(),
            'images' => $content !== null ? Gallery::images($content, self::COLLECTION) : new Collection,
        ]);
    }

    /**
     * Menyimpan teks overview dan judul bagian. Isian yang dikosongkan tidak disimpan: situs lalu memakai bahasa
     * lain (overview) atau judul bawaan (judul bagian).
     */
    public function update(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $rules = [];
        $attributes = [];
        foreach (self::LOCALES as $locale => $language) {
            $rules['overview_title.'.$locale] = ['nullable', 'string', 'max:'.self::MAX_TITLE];
            $rules['overview_description.'.$locale] = ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION];
            $attributes['overview_title.'.$locale] = 'judul overview ('.$language.')';
            $attributes['overview_description.'.$locale] = 'deskripsi overview ('.$language.')';
            foreach (self::SECTIONS as $section) {
                $rules['section_titles.'.$section.'.'.$locale] = ['nullable', 'string', 'max:'.self::MAX_SECTION_TITLE];
                $attributes['section_titles.'.$section.'.'.$locale] = 'judul "'.trans('site.home.sections.'.$section, [], 'id').'" ('.$language.')';
            }
        }
        $data = $request->validate($rules, [], $attributes);

        $sections = [];
        foreach (self::SECTIONS as $section) {
            $titles = self::texts($data['section_titles'][$section] ?? []);
            if ($titles !== null) {
                $sections[$section] = $titles;
            }
        }

        HotelContent::query()->firstOrNew(['hotel_id' => $hotel->id])->fill([
            'overview_title' => self::texts($data['overview_title'] ?? []),
            'overview_description' => self::texts($data['overview_description'] ?? []),
            'section_titles' => $sections === [] ? null : $sections,
        ])->save();

        return redirect()->route('admin.home-content.edit')->with('status', 'Konten beranda disimpan.');
    }

    public function storeImage(Request $request): RedirectResponse
    {
        $content = HotelContent::query()->firstOrCreate(['hotel_id' => $this->hotel($request)->id]);

        if (Gallery::spaceLeft($content, self::COLLECTION, self::OVERVIEW_IMAGES) === 0) {
            return $this->toImages()->with('error', 'Sudah ada '.self::OVERVIEW_IMAGES.' gambar overview. Hapus salah satunya dulu sebelum menambah.');
        }

        $request->validateWithBag('images', Gallery::rules($content, self::COLLECTION, self::OVERVIEW_IMAGES),
            Gallery::messages($content, self::COLLECTION, self::OVERVIEW_IMAGES));

        /** @var list<UploadedFile> $files */
        $files = array_values((array) $request->file('images'));
        $added = Gallery::add($content, self::COLLECTION, $files);

        return $this->toImages()->with('status', $added.' gambar overview ditambahkan.');
    }

    public function moveImage(Request $request, int $image): RedirectResponse
    {
        $content = $this->content($request);
        $media = Gallery::find($content, self::COLLECTION, $image);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        Gallery::move($content, self::COLLECTION, $media, $data['direction'] === 'up' ? -1 : 1);

        return $this->toImages();
    }

    public function destroyImage(Request $request, int $image): RedirectResponse
    {
        $content = $this->content($request);

        Gallery::delete(Gallery::find($content, self::COLLECTION, $image));

        return $this->toImages()->with('status', 'Gambar overview dihapus.');
    }

    /**
     * Teks per bahasa tanpa isian kosong; null bila semuanya kosong.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, string>|null
     */
    public static function texts(array $values): ?array
    {
        $texts = [];
        foreach (array_keys(self::LOCALES) as $locale) {
            $value = $values[$locale] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $texts[$locale] = $value;
            }
        }

        return $texts === [] ? null : $texts;
    }

    private function toImages(): RedirectResponse
    {
        return redirect()->to(route('admin.home-content.edit').'#gambar-overview');
    }

    private function content(Request $request): HotelContent
    {
        return HotelContent::query()->where('hotel_id', $this->hotel($request)->id)->firstOrFail();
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
