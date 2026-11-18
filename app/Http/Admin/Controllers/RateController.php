<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\RateCalendar;
use App\Domain\Inventory\RateUpdate;
use App\Domain\Inventory\UpdateRoomRates;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Kalender harga dan jatah kamar hotel aktif (matriks fitur E-13, K-09): staf mengisi harga dan jatah per malam, satu
 * malam atau banyak malam sekaligus, dan melihat terjual serta sisanya. Hanya kamar hotel aktif (TL-07); hak aksesnya
 * permission rooms.manage (routes/admin.php).
 */
final class RateController extends Controller
{
    /** Hari dalam seminggu menurut ISO 8601, Senin = 1. */
    public const array WEEKDAYS = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function index(Request $request, RateCalendar $calendar, UpdateRoomRates $rates): View
    {
        $rooms = $this->rooms($this->hotel($request));
        // Tanpa pilihan, kamar aktif pertama; kamar nonaktif tetap bisa dipilih.
        $room = $rooms->firstWhere('id', (int) $request->query('room')) ?? $rooms->firstWhere('is_active', true) ?? $rooms->first();
        $month = self::month($request->query('month'));
        $nights = $room !== null ? $calendar->month($room, $month) : [];
        $editDate = self::date($request->query('date'));

        return view('admin.rates.index', [
            'rooms' => $rooms,
            'room' => $room,
            'month' => $month,
            'nights' => $nights,
            // Malam yang sedang diubah, hanya bila ada di bulan ini dan belum lewat.
            'editing' => collect($nights)->first(fn ($night): bool => ! $night->past && $night->date->toDateString() === $editDate?->toDateString()),
            'history' => $room !== null ? $rates->history($room) : collect(),
        ]);
    }

    /**
     * Mengubah harga dan jatah satu malam.
     */
    public function update(Request $request, UpdateRoomRates $rates): RedirectResponse
    {
        $room = $this->room($request);
        self::normalizeNumbers($request);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            ...self::valueRules(),
        ], self::messages());

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date']);
        $result = $rates->apply($room, [$date], self::value($data, 'price'), self::value($data, 'allotment'), $this->staff($request));

        return $this->back($room, $date, $result);
    }

    /**
     * Mengubah harga dan/atau jatah banyak malam sekaligus: rentang tanggal dan hari dalam seminggu, seperti di sistem
     * lama. Baris yang belum ada dibuat.
     */
    public function bulk(Request $request, UpdateRoomRates $rates): RedirectResponse
    {
        $room = $this->room($request);
        self::normalizeNumbers($request);

        // Galat formulir ini terpisah (bag "bulk") dari formulir satu malam, yang memakai nama isian yang sama.
        $data = $request->validateWithBag('bulk', [
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            ...self::valueRules(),
        ], self::messages());

        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from']);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to']);

        if ($from->diffInDays($to) + 1 > UpdateRoomRates::MAX_NIGHTS) {
            return back()->withInput()->withErrors(['to' => 'Rentang paling panjang '.UpdateRoomRates::MAX_NIGHTS.' malam.'], 'bulk');
        }

        $days = array_values(array_unique(array_map('intval', $data['days'])));
        $nights = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            if (in_array($day->dayOfWeekIso, $days, true)) {
                $nights[] = CarbonImmutable::instance($day)->startOfDay();
            }
        }

        if ($nights === []) {
            return back()->withInput()->withErrors(['days' => 'Tidak ada malam di rentang itu yang jatuh pada hari yang dipilih.'], 'bulk');
        }

        sort($days);
        $result = $rates->apply($room, $nights, self::value($data, 'price'), self::value($data, 'allotment'), $this->staff($request), [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'weekdays' => $days,
        ]);

        return $this->back($room, $from, $result);
    }

    private function back(Room $room, CarbonImmutable $month, RateUpdate $result): RedirectResponse
    {
        $message = match (true) {
            $result->changed === 0 => 'Tidak ada yang berubah: nilai malam yang dipilih sudah sama.',
            $result->unchanged > 0 => 'Diubah untuk '.$result->changed.' malam; '.$result->unchanged.' malam lain sudah bernilai sama.',
            default => 'Diubah untuk '.$result->changed.' malam.',
        };

        $redirect = redirect()->route('admin.rates.index', ['room' => $room->id, 'month' => $month->format('Y-m')])->with('status', $message);

        return $result->belowSold > 0
            ? $redirect->with('warning', 'Pada '.$result->belowSold.' malam, jatah lebih kecil dari kamar yang sudah terjual. Booking yang ada tetap berlaku, dan sisanya 0.')
            : $redirect;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function valueRules(): array
    {
        return [
            'price' => ['nullable', 'integer', 'min:0', 'max:'.UpdateRoomRates::MAX_PRICE, 'required_without:allotment'],
            'allotment' => ['nullable', 'integer', 'min:0', 'max:'.UpdateRoomRates::MAX_ALLOTMENT],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function messages(): array
    {
        return [
            'price.required_without' => 'Isi harga, jatah, atau keduanya.',
            'date.after_or_equal' => 'Malam yang sudah lewat tidak bisa diubah.',
            'from.after_or_equal' => 'Malam yang sudah lewat tidak bisa diubah.',
            'days.required' => 'Pilih paling sedikit satu hari.',
            'days.min' => 'Pilih paling sedikit satu hari.',
        ];
    }

    /**
     * Harga boleh diketik dengan pemisah ribuan atau awalan "Rp", seperti di sistem lama; tanda minus tetap ditolak.
     */
    private static function normalizeNumbers(Request $request): void
    {
        foreach (['price', 'allotment'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => (string) preg_replace('/^rp|[\s.,]/i', '', trim($value))]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function value(array $data, string $field): ?int
    {
        $value = $data[$field] ?? null;

        return $value === null || $value === '' ? null : (int) $value;
    }

    private function room(Request $request): Room
    {
        $room = $this->rooms($this->hotel($request))->firstWhere('id', (int) $request->input('room'));
        abort_if($room === null, 404);

        return $room;
    }

    /**
     * Kamar hotel itu, termasuk yang nonaktif, menurut urutan tampil.
     *
     * @return Collection<int, Room>
     */
    private function rooms(Hotel $hotel): Collection
    {
        return Room::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->get(['id', 'hotel_id', 'name', 'is_active']);
    }

    private function hotel(Request $request): Hotel
    {
        $hotel = $this->activeHotel->for($this->staff($request));
        abort_if($hotel === null, 403, 'Akun Anda belum ditugaskan ke hotel mana pun.');

        return $hotel;
    }

    private function staff(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }

    private static function month(mixed $value): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1) {
            return CarbonImmutable::createFromFormat('!Y-m', $value)->startOfMonth();
        }

        return CarbonImmutable::today()->startOfMonth();
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        return $date !== null && $date->format('Y-m-d') === $value ? $date : null;
    }
}
