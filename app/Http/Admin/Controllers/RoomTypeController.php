<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\SortOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Tipe kamar hotel aktif (matriks fitur E-12; sistem lama tidak punya layarnya): tambah, ganti nama, urutan tampil, dan
 * hapus tipe yang tidak dipakai. Hak aksesnya permission rooms.manage (routes/admin.php).
 */
final class RoomTypeController extends Controller
{
    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function index(Request $request): View
    {
        $types = RoomType::query()
            ->where('hotel_id', $this->hotel($request)->id)
            // Juga kamar yang sudah dihapus: barisnya tetap merujuk tipe ini, jadi tipe itu tidak bisa dihapus.
            ->withCount(['rooms', 'rooms as all_rooms_count' => fn (Builder $query) => $query->withoutGlobalScope(SoftDeletingScope::class)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin.room-types.index', ['types' => $types]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $data = $request->validateWithBag('create', ['name' => self::nameRules($hotel)], self::messages());

        RoomType::query()->create([
            'hotel_id' => $hotel->id,
            'name' => $data['name'],
            'sort_order' => SortOrder::next(RoomType::query()->where('hotel_id', $hotel->id)),
        ]);

        return redirect()->route('admin.room-types.index')->with('status', 'Tipe kamar "'.$data['name'].'" ditambahkan.');
    }

    public function update(Request $request, int $roomType): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $type = $this->type($hotel, $roomType);
        // Setiap baris punya formulirnya sendiri, jadi galatnya disimpan per tipe.
        $data = $request->validateWithBag('type-'.$type->id, ['name' => self::nameRules($hotel, $type)], self::messages());

        $type->update(['name' => $data['name']]);

        return redirect()->route('admin.room-types.index')->with('status', 'Nama tipe kamar disimpan.');
    }

    public function move(Request $request, int $roomType): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $type = $this->type($hotel, $roomType);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        SortOrder::move(RoomType::query()->where('hotel_id', $hotel->id), $type, $data['direction'] === 'up' ? -1 : 1);

        return redirect()->route('admin.room-types.index');
    }

    public function destroy(Request $request, int $roomType): RedirectResponse
    {
        $type = $this->type($this->hotel($request), $roomType);

        // Kamar yang sudah dihapus tetap merujuk tipenya, jadi tipe itu juga tidak bisa dihapus.
        if (Room::withTrashed()->where('room_type_id', $type->id)->exists()) {
            return redirect()->route('admin.room-types.index')
                ->with('error', 'Tipe "'.$type->name.'" masih dipakai kamar, termasuk kamar yang sudah dihapus, jadi tidak bisa dihapus.');
        }

        $type->delete();

        return redirect()->route('admin.room-types.index')->with('status', 'Tipe kamar "'.$type->name.'" dihapus.');
    }

    /**
     * @return list<mixed>
     */
    private static function nameRules(Hotel $hotel, ?RoomType $ignore = null): array
    {
        return ['required', 'string', 'max:50', Rule::unique('room_types', 'name')->where('hotel_id', $hotel->id)->ignore($ignore?->id)];
    }

    /**
     * @return array<string, string>
     */
    private static function messages(): array
    {
        return ['name.unique' => 'Tipe kamar dengan nama itu sudah ada di hotel ini.'];
    }

    private function type(Hotel $hotel, int $id): RoomType
    {
        return RoomType::query()->where('hotel_id', $hotel->id)->findOrFail($id);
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
