<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalog\Event;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Pengalihan permanen (301) dari alamat situs lama ke alamat situs baru, supaya tautan di mesin pencari,
 * media sosial, dan email lama tetap bekerja setelah cutover.
 *
 * Bila halaman tujuannya sudah tidak ada, pengunjung dialihkan ke daftar terdekat, bukan ke halaman 404.
 */
final class LegacyRedirectController extends Controller
{
    /**
     * Detail kamar lama. Bentuk alamatnya beragam: "room/detail-room-mobile/{id}/{id terenkripsi}",
     * "room/detail-room/{nama kamar}/{id}", dan "room/detail-room-mobile/{nama kamar}/{id}". Bagian terenkripsi
     * memakai kunci aplikasi lama, jadi kamar dicari dari ID polos atau namanya.
     */
    public function room(CurrentHotel $currentHotel, string $first, string $second): RedirectResponse
    {
        $hotel = $currentHotel->require();

        $room = match (true) {
            ctype_digit($first) => $this->findRoom($hotel, (int) $first),
            ctype_digit($second) => $this->findRoom($hotel, (int) $second),
            default => $this->rooms($hotel)->where('name', $first)->first(),
        };

        return $room === null
            ? $this->permanent(route('rooms.index'))
            : $this->permanent(route('rooms.show', $room->urlKey()));
    }

    /**
     * Halaman reservasi lama yang menunjuk satu kamar lewat ID-nya.
     */
    public function roomById(CurrentHotel $currentHotel, string $id): RedirectResponse
    {
        $room = ctype_digit($id) ? $this->findRoom($currentHotel->require(), (int) $id) : null;

        return $room === null
            ? $this->permanent(route('rooms.index'))
            : $this->permanent(route('rooms.show', $room->urlKey()));
    }

    public function event(CurrentHotel $currentHotel, string $id): RedirectResponse
    {
        $event = ctype_digit($id)
            ? Event::query()->where('hotel_id', $currentHotel->require()->id)->find((int) $id)
            : null;

        return $event === null
            ? $this->permanent(route('events.index'))
            : $this->permanent(route('events.show', $event->urlKey()));
    }

    /**
     * Kategori galeri lama. Subkategori diarahkan ke bagiannya di kategori utama.
     */
    public function gallery(CurrentHotel $currentHotel, string $id): RedirectResponse
    {
        $category = ctype_digit($id)
            ? GalleryCategory::query()->where('hotel_id', $currentHotel->require()->id)->with('parent')->find((int) $id)
            : null;

        if ($category === null) {
            return $this->permanent(route('facilities.index'));
        }

        return $category->parent === null
            ? $this->permanent(route('gallery.show', $category->urlKey()))
            : $this->permanent(route('gallery.show', $category->parent->urlKey()).'#sub-'.$category->id);
    }

    /**
     * Berkas gambar lama di folder "assets", misalnya logo hotel di email yang pernah terkirim.
     * Gambar dicari dari nama berkas lamanya, yang dicatat saat gambar dipindahkan (legacy:import-media).
     */
    public function image(string $path): RedirectResponse
    {
        $file = basename($path);

        abort_unless(preg_match('/\.(jpe?g|png|gif|webp)$/i', $file) === 1, 404);

        $media = Media::query()->where('custom_properties->legacy_file', $file)->orderBy('id')->first();

        abort_if($media === null, 404);

        return $this->permanent($media->hasGeneratedConversion('large') ? $media->getUrl('large') : $media->getUrl());
    }

    private function findRoom(Hotel $hotel, int $id): ?Room
    {
        return $this->rooms($hotel)->find($id);
    }

    /**
     * @return Builder<Room>
     */
    private function rooms(Hotel $hotel): Builder
    {
        return Room::query()->where('hotel_id', $hotel->id)->where('is_active', true);
    }

    private function permanent(string $url): RedirectResponse
    {
        return redirect()->to($url, 301);
    }
}
