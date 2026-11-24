<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\NightlyRates;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\ChangeLog;
use App\Support\Gallery;
use App\Support\Money;
use App\Support\SortOrder;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kamar hotel aktif (matriks fitur E-11): daftar, tambah, ubah, urutan tampil, dan hapus. Harga dan jatah per malam
 * diatur di kalender (RateController). Hak aksesnya permission rooms.manage (routes/admin.php); kamar hotel lain dan
 * kamar yang sudah dihapus dijawab 404.
 */
final class RoomController extends Controller
{
    /** Jenis kasur yang ditawarkan; "single" hanya ada di booking lama. */
    public const array BED_TYPES = ['double' => 'Double', 'twin' => 'Twin'];

    public const int MAX_CAPACITY = 20;

    /** Log jejak perubahan kamar (E-26): harga normal dipakai malam yang belum punya tarif, jadi ikut menentukan harga. */
    public const string LOG = 'rooms';

    public function __construct(private readonly ActiveHotel $activeHotel, private readonly ChangeLog $changes) {}

    public function index(Request $request): View
    {
        $rooms = Room::query()
            ->where('hotel_id', $this->hotel($request)->id)
            ->with('roomType')
            ->withCount('media')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin.rooms.index', ['rooms' => $rooms]);
    }

    public function create(Request $request): View
    {
        $room = new Room(['capacity' => 2, 'bed_type' => BedType::Double, 'includes_breakfast' => true, 'has_wifi' => true, 'is_active' => true]);

        return view('admin.rooms.form', ['room' => $room, 'types' => $this->types($this->hotel($request)), 'unfinished' => 0]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $room = Room::query()->create($this->validated($request, $hotel) + [
            'hotel_id' => $hotel->id,
            // Kolom lama (rooms_qty, sekadar penanda tampil); stok ditentukan jatah per malam di kalender.
            'total_units' => 1,
            'sort_order' => SortOrder::next(Room::query()->where('hotel_id', $hotel->id)),
        ]);
        $this->changes->record(self::LOG, $room, $this->staff($request), 'created', 'Kamar ditambahkan', $room->name,
            ['Harga normal: '.Money::rupiah($room->base_price), $room->is_active ? 'Aktif' : 'Nonaktif'], $hotel->id);

        return redirect()->route('admin.rooms.edit', ['room' => $room->id])
            ->with('status', 'Kamar ditambahkan. Isi harga dan jatahnya di kalender sebelum kamar ini bisa dipesan.');
    }

    public function edit(Request $request, int $room): View
    {
        $hotel = $this->hotel($request);
        $model = $this->room($hotel, $room);

        return view('admin.rooms.form', [
            'room' => $model,
            'types' => $this->types($hotel),
            'unfinished' => self::unfinishedBookings($model),
            'images' => Gallery::images($model, RoomImageController::COLLECTION),
            'history' => $this->changes->of(self::LOG, $model),
        ]);
    }

    /**
     * Menyimpan kamar, lalu mencatat apa yang berubah, misalnya harga normal atau status aktifnya.
     */
    public function update(Request $request, int $room): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $model = $this->room($hotel, $room);
        $before = self::snapshot($model);

        $model->update($this->validated($request, $hotel));

        $changes = ChangeLog::changes($before, self::snapshot($model), self::labels());
        if ($changes !== []) {
            $this->changes->record(self::LOG, $model, $this->staff($request), 'updated', 'Data kamar diubah', $model->name, $changes, $hotel->id);
        }

        return redirect()->route('admin.rooms.edit', ['room' => $model->id])->with('status', 'Kamar disimpan.');
    }

    public function move(Request $request, int $room): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $model = $this->room($hotel, $room);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        SortOrder::move(Room::query()->where('hotel_id', $hotel->id), $model, $data['direction'] === 'up' ? -1 : 1);

        return redirect()->route('admin.rooms.index');
    }

    /**
     * Menghapus kamar (soft delete). Kamar harus nonaktif dulu, jadi sudah tidak bisa dipesan, dan tidak boleh punya
     * booking yang belum selesai. Booking lama tetap menyimpan nama kamarnya sendiri.
     */
    public function destroy(Request $request, int $room): RedirectResponse
    {
        $model = $this->room($this->hotel($request), $room);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Centang konfirmasi untuk menghapus kamar ini.']);

        if ($model->is_active) {
            return back()->with('error', 'Nonaktifkan kamar ini dulu, supaya tidak bisa dipesan lagi, baru hapus.');
        }

        $unfinished = self::unfinishedBookings($model);
        if ($unfinished > 0) {
            return back()->with('error', 'Kamar ini masih punya '.$unfinished.' booking yang belum selesai (menunggu bayar atau lunas, belum check-out). Hapus setelah booking itu selesai.');
        }

        $model->delete();
        $this->changes->record(self::LOG, $model, $this->staff($request), 'deleted', 'Kamar dihapus', $model->name, [], $model->hotel_id);

        return redirect()->route('admin.rooms.index')->with('status', 'Kamar "'.$model->name.'" dihapus. Booking lamanya tetap menyimpan nama kamar ini.');
    }

    /**
     * Nilai kamar yang dibandingkan untuk jejak perubahan, sudah dalam bentuk yang dibaca staf.
     *
     * @return array<string, string|bool|null>
     */
    private static function snapshot(Room $room): array
    {
        return [
            'name' => $room->name,
            'type' => RoomType::query()->whereKey($room->room_type_id)->value('name'),
            'description' => $room->description,
            'capacity' => $room->capacity.' orang',
            'bed' => self::BED_TYPES[$room->bed_type->value] ?? ucfirst($room->bed_type->value),
            'price' => Money::rupiah($room->base_price),
            'breakfast' => $room->includes_breakfast,
            'wifi' => $room->has_wifi,
            'smoking' => $room->is_smoking,
            'extrabed' => $room->allows_extrabed,
            'active' => $room->is_active,
        ];
    }

    /**
     * @return array<string, string|Closure(string|bool|null): string>
     */
    private static function labels(): array
    {
        return [
            'name' => 'Nama',
            'type' => 'Tipe kamar',
            'description' => static fn (): string => 'Deskripsi diubah',
            'capacity' => 'Kapasitas',
            'bed' => 'Jenis kasur',
            'price' => 'Harga normal',
            'breakfast' => static fn (string|bool|null $on): string => $on === true ? 'Termasuk sarapan' : 'Tanpa sarapan',
            'wifi' => static fn (string|bool|null $on): string => $on === true ? 'Dengan wifi' : 'Tanpa wifi',
            'smoking' => static fn (string|bool|null $on): string => $on === true ? 'Boleh merokok' : 'Dilarang merokok',
            'extrabed' => static fn (string|bool|null $on): string => $on === true ? 'Boleh extrabed' : 'Tanpa extrabed',
            'active' => static fn (string|bool|null $on): string => $on === true ? 'Diaktifkan' : 'Dinonaktifkan',
        ];
    }

    private function staff(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }

    /**
     * Booking yang masih memegang kamar ini: menunggu bayar atau lunas, dan belum check-out.
     */
    private static function unfinishedBookings(Room $room): int
    {
        return Booking::query()
            ->whereIn('status', BookingStatus::holdingInventory())
            ->where('check_out_date', '>', today()->toDateString())
            ->whereHas('rooms', fn (Builder $lines) => $lines->where('room_id', $room->id))
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Hotel $hotel): array
    {
        // Harga boleh diketik dengan pemisah ribuan atau awalan "Rp", seperti di kalender harga.
        $price = $request->input('base_price');
        if (is_string($price)) {
            $request->merge(['base_price' => Money::input($price)]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'room_type_id' => ['required', 'integer', Rule::exists('room_types', 'id')->where('hotel_id', $hotel->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'capacity' => ['required', 'integer', 'between:1,'.self::MAX_CAPACITY],
            'bed_type' => ['required', Rule::in(array_keys(self::BED_TYPES))],
            'base_price' => ['required', 'integer', 'min:0', 'max:'.NightlyRates::MAX_PRICE],
        ]);

        return $data + [
            'includes_breakfast' => $request->boolean('includes_breakfast'),
            'has_wifi' => $request->boolean('has_wifi'),
            'is_smoking' => $request->boolean('is_smoking'),
            'allows_extrabed' => $request->boolean('allows_extrabed'),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * @return Collection<int, RoomType>
     */
    private function types(Hotel $hotel): Collection
    {
        return RoomType::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);
    }

    private function room(Hotel $hotel, int $id): Room
    {
        return Room::query()->where('hotel_id', $hotel->id)->findOrFail($id);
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
