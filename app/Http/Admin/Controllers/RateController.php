<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedRateSheet;
use App\Domain\Inventory\NightlyRates;
use App\Domain\Inventory\RateCalendar;
use App\Domain\Inventory\RateSheet;
use App\Domain\Inventory\RateSheets;
use App\Domain\Inventory\RateUpdate;
use App\Domain\Inventory\RoomRateSheet;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Kalender harga dan jatah hotel aktif (matriks fitur E-13, E-14, K-09): staf mengisi harga dan jatah per malam untuk
 * setiap kamar dan untuk extrabed hotel, satu malam atau banyak malam sekaligus, dan melihat terjual serta sisanya.
 * Lembar extrabed dipilih dengan sheet=extrabed, lembar kamar dengan room=ID. Hanya hotel aktif (TL-07); hak aksesnya
 * permission rooms.manage (routes/admin.php).
 */
final class RateController extends Controller
{
    /** Hari dalam seminggu menurut ISO 8601, Senin = 1. */
    public const array WEEKDAYS = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    public const string EXTRABED = 'extrabed';

    public function __construct(private readonly ActiveHotel $activeHotel, private readonly RateSheets $sheets) {}

    public function index(Request $request, RateCalendar $calendar, NightlyRates $rates): View
    {
        $hotel = $this->hotel($request);
        $rooms = $this->rooms($hotel);
        $extrabeds = $request->query('sheet') === self::EXTRABED;
        // Tanpa pilihan, kamar aktif pertama; kamar nonaktif tetap bisa dipilih.
        $room = $extrabeds ? null : ($rooms->firstWhere('id', (int) $request->query('room')) ?? $rooms->firstWhere('is_active', true) ?? $rooms->first());
        $sheet = match (true) {
            $extrabeds => $this->sheets->extrabeds($hotel),
            $room !== null => $this->sheets->room($room),
            default => null,
        };
        $month = self::month($request->query('month'));
        $nights = $sheet !== null ? $calendar->month($sheet, $month) : [];
        $editDate = self::date($request->query('date'));

        return view('admin.rates.index', [
            'hotel' => $hotel,
            'rooms' => $rooms,
            'room' => $room,
            'extrabeds' => $extrabeds,
            'target' => $sheet !== null ? self::target($sheet) : null,
            'month' => $month,
            'nights' => $nights,
            // Malam yang sedang diubah, hanya bila ada di bulan ini dan belum lewat.
            'editing' => collect($nights)->first(fn ($night): bool => ! $night->past && $night->date->toDateString() === $editDate?->toDateString()),
            'history' => $sheet !== null ? $rates->history($sheet) : collect(),
        ]);
    }

    /**
     * Mengubah harga dan jatah satu malam, atau menjadikannya belum diatur lagi (clear=1, isian harga dan jatah
     * diabaikan). Isian yang kosong tetap berarti tidak diubah.
     */
    public function update(Request $request, NightlyRates $rates): RedirectResponse
    {
        $sheet = $this->sheet($request);
        $clear = $request->boolean('clear');
        self::normalizeNumbers($request);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            ...($clear ? [] : self::valueRules()),
        ], self::messages());

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date']);
        $result = $clear
            ? $rates->clear($sheet, [$date], $this->staff($request))
            : $rates->apply($sheet, [$date], self::value($data, 'price'), self::value($data, 'allotment'), $this->staff($request));

        return $this->back($sheet, $date, $result, $clear);
    }

    /**
     * Mengubah harga dan/atau jatah banyak malam sekaligus: rentang tanggal dan hari dalam seminggu, seperti di sistem
     * lama. Baris yang belum ada dibuat. Dengan clear=1, malam yang dipilih dijadikan belum diatur lagi.
     */
    public function bulk(Request $request, NightlyRates $rates): RedirectResponse
    {
        $sheet = $this->sheet($request);
        $clear = $request->boolean('clear');
        self::normalizeNumbers($request);

        // Galat formulir ini terpisah (bag "bulk") dari formulir satu malam, yang memakai nama isian yang sama.
        $data = $request->validateWithBag('bulk', [
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            ...($clear ? [] : self::valueRules()),
        ], self::messages());

        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from']);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to']);

        if ($from->diffInDays($to) + 1 > NightlyRates::MAX_NIGHTS) {
            return back()->withInput()->withErrors(['to' => 'Rentang paling panjang '.NightlyRates::MAX_NIGHTS.' malam.'], 'bulk');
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
        $context = [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'weekdays' => $days,
        ];
        $result = $clear
            ? $rates->clear($sheet, $nights, $this->staff($request), $context)
            : $rates->apply($sheet, $nights, self::value($data, 'price'), self::value($data, 'allotment'), $this->staff($request), $context);

        return $this->back($sheet, $from, $result, $clear);
    }

    private function back(RateSheet $sheet, CarbonImmutable $month, RateUpdate $result, bool $clear = false): RedirectResponse
    {
        $message = match (true) {
            $clear && $result->changed === 0 => 'Tidak ada yang berubah: malam yang dipilih memang belum diatur.',
            $clear && $result->unchanged > 0 => 'Dijadikan belum diatur untuk '.$result->changed.' malam; '.$result->unchanged.' malam lain memang belum diatur.',
            $clear => 'Dijadikan belum diatur untuk '.$result->changed.' malam.',
            $result->changed === 0 => 'Tidak ada yang berubah: nilai malam yang dipilih sudah sama.',
            $result->unchanged > 0 => 'Diubah untuk '.$result->changed.' malam; '.$result->unchanged.' malam lain sudah bernilai sama.',
            default => 'Diubah untuk '.$result->changed.' malam.',
        };

        $redirect = redirect()->route('admin.rates.index', self::target($sheet) + ['month' => $month->format('Y-m')])->with('status', $message);
        $unit = $sheet instanceof ExtrabedRateSheet ? 'extrabed' : 'kamar';
        $warning = $clear
            ? 'Pada '.$result->belowSold.' malam sudah ada '.$unit.' yang terjual. Booking yang ada tetap berlaku.'
            : 'Pada '.$result->belowSold.' malam, jatah lebih kecil dari '.$unit.' yang sudah terjual. Booking yang ada tetap berlaku, dan sisanya 0.';

        return $result->belowSold > 0 ? $redirect->with('warning', $warning) : $redirect;
    }

    /**
     * Isian alamat dan formulir yang menunjuk lembar tarif ini.
     *
     * @return array<string, int|string>
     */
    private static function target(RateSheet $sheet): array
    {
        return $sheet instanceof RoomRateSheet ? ['room' => $sheet->room->id] : ['sheet' => self::EXTRABED];
    }

    /**
     * @return array<string, list<string>>
     */
    private static function valueRules(): array
    {
        return [
            'price' => ['nullable', 'integer', 'min:0', 'max:'.NightlyRates::MAX_PRICE, 'required_without:allotment'],
            'allotment' => ['nullable', 'integer', 'min:0', 'max:'.NightlyRates::MAX_ALLOTMENT],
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
                $request->merge([$field => Money::input($value)]);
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

    /**
     * Lembar tarif yang diubah: extrabed hotel aktif, atau kamar hotel aktif (404 untuk kamar hotel lain).
     */
    private function sheet(Request $request): RateSheet
    {
        $hotel = $this->hotel($request);
        if ($request->input('sheet') === self::EXTRABED) {
            return $this->sheets->extrabeds($hotel);
        }

        $room = $this->rooms($hotel)->firstWhere('id', (int) $request->input('room'));
        abort_if($room === null, 404);

        return $this->sheets->room($room);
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
