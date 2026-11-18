<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Gallery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Gambar kamar hotel aktif (matriks fitur E-11): unggah, urutan, dan hapus, lewat Gallery. Gambar pertama menjadi
 * sampul kamar di situs. Hak aksesnya permission rooms.manage (routes/admin.php); kamar hotel lain dan gambar kamar
 * lain dijawab 404.
 */
final class RoomImageController extends Controller
{
    public const string COLLECTION = 'images';

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function store(Request $request, int $room): RedirectResponse
    {
        $model = $this->room($request, $room);

        if (Gallery::spaceLeft($model, self::COLLECTION) === 0) {
            return $this->back($model)->with('error', 'Kamar ini sudah punya '.Gallery::MAX_IMAGES.' gambar. Hapus gambar lama dulu sebelum menambah.');
        }

        $request->validateWithBag('images', Gallery::rules($model, self::COLLECTION), Gallery::messages($model, self::COLLECTION));

        /** @var list<UploadedFile> $files */
        $files = array_values((array) $request->file('images'));
        $added = Gallery::add($model, self::COLLECTION, $files);

        return $this->back($model)->with('status', $added.' gambar ditambahkan. Ukuran kecil dan besarnya disiapkan di latar belakang.');
    }

    public function move(Request $request, int $room, int $image): RedirectResponse
    {
        $model = $this->room($request, $room);
        $media = Gallery::find($model, self::COLLECTION, $image);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        Gallery::move($model, self::COLLECTION, $media, $data['direction'] === 'up' ? -1 : 1);

        return $this->back($model);
    }

    public function destroy(Request $request, int $room, int $image): RedirectResponse
    {
        $model = $this->room($request, $room);

        Gallery::delete(Gallery::find($model, self::COLLECTION, $image));

        return $this->back($model)->with('status', 'Gambar dihapus.');
    }

    private function back(Room $room): RedirectResponse
    {
        return redirect()->to(route('admin.rooms.edit', ['room' => $room->id]).'#gambar');
    }

    private function room(Request $request, int $id): Room
    {
        return Room::query()->where('hotel_id', $this->hotel($request)->id)->findOrFail($id);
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
