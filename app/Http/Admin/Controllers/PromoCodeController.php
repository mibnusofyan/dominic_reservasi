<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\NightlyRates;
use App\Domain\Promotion\PromoCode;
use App\Domain\Promotion\PromoDiscountType;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\ChangeLog;
use App\Support\Money;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kode promo di panel admin (matriks fitur E-17, pengganti voucher; MATRIKS-FITUR.md Lampiran A). Staf mengelola kode
 * hotel aktifnya dan melihat kode yang berlaku di semua hotel; hanya super admin yang membuat dan mengubah kode untuk
 * semua hotel. Kode milik hotel lain dijawab 404 (TL-07). Hak aksesnya permission promo-codes.manage (routes/admin.php).
 *
 * Kode yang sudah dipakai booking tidak bisa dihapus atau diganti teksnya, karena potongan booking merujuknya. Potongan
 * yang sudah tercatat di booking tidak berubah bila aturan kodenya diubah.
 */
final class PromoCodeController extends Controller
{
    public const int MAX_DESCRIPTION = 191;

    /** Potongan nominal, batas potongan, dan minimal transaksi paling besar, sama dengan batas harga kamar. */
    public const int MAX_AMOUNT = NightlyRates::MAX_PRICE;

    /** Potongan 100% selalu menghabiskan seluruh pesanan, yang ditolak saat checkout (K-15). */
    public const int MAX_PERCENT = 99;

    public const int MAX_QUOTA = 100_000;

    public const int MAX_PER_MEMBER = 100;

    private const int BOOKINGS_PER_PAGE = 25;

    /** Log jejak perubahan kode promo (E-26): aturan potongannya ikut menentukan harga. */
    public const string LOG = 'promo-codes';

    public function __construct(private readonly ActiveHotel $activeHotel, private readonly ChangeLog $changes) {}

    /**
     * Kode hotel aktif dan kode untuk semua hotel, terbaru lebih dulu, dengan pemakaiannya.
     */
    public function index(Request $request): View
    {
        return view('admin.promo-codes.index', [
            'codes' => $this->visible($this->hotel($request))->withCount('holdingUses as uses_count')->latest('id')->get(),
            'canManageAll' => $this->staff($request)->isSuperAdmin(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->hotel($request);

        return view('admin.promo-codes.form', [
            'code' => new PromoCode(['discount_type' => PromoDiscountType::Fixed, 'per_member_limit' => 1, 'is_active' => true, 'starts_on' => today()]),
            'canEdit' => true,
            'canManageAll' => $this->staff($request)->isSuperAdmin(),
            'used' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $staff = $this->staff($request);

        $code = PromoCode::query()->create($this->validated($request, $hotel, $staff) + ['created_by' => $staff->id]);
        $created = self::snapshot($code);
        $this->changes->record(self::LOG, $code, $staff, 'created', 'Kode promo ditambahkan', $code->code,
            ['Potongan: '.$created['discount'], 'Masa berlaku: '.$created['period'], 'Berlaku di: '.$created['scope']], $code->hotel_id);

        return redirect()->route('admin.promo-codes.edit', ['promoCode' => $code->id])
            ->with('status', 'Kode promo '.$code->code.' ditambahkan.');
    }

    /**
     * Halaman satu kode: formulirnya, atau rinciannya saja bila staf tidak boleh mengubahnya, beserta pemakaiannya dan
     * booking hotel aktif yang memakainya.
     */
    public function edit(Request $request, int $promoCode): View
    {
        $hotel = $this->hotel($request);
        $staff = $this->staff($request);
        $model = $this->code($hotel, $promoCode);

        return view('admin.promo-codes.form', [
            'code' => $model,
            'canEdit' => $this->canEdit($staff, $model),
            'canManageAll' => $staff->isSuperAdmin(),
            'used' => $model->bookingDiscounts()->exists(),
            'uses' => $model->holdingUses()->count(),
            'bookings' => Booking::query()
                ->where('hotel_id', $hotel->id)
                ->whereHas('discounts', fn (Builder $discounts) => $discounts->where('promo_code_id', $model->id))
                ->with('discounts')
                ->latest('id')
                ->paginate(self::BOOKINGS_PER_PAGE)
                ->fragment('pemakaian'),
            'history' => $this->changes->of(self::LOG, $model),
        ]);
    }

    public function update(Request $request, int $promoCode): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $staff = $this->staff($request);
        $model = $this->code($hotel, $promoCode);

        abort_unless($this->canEdit($staff, $model), 403, 'Kode promo untuk semua hotel hanya bisa diubah super admin.');

        $before = self::snapshot($model);
        $model->update($this->validated($request, $hotel, $staff, $model));

        $changes = ChangeLog::changes($before, self::snapshot($model), self::labels());
        if ($changes !== []) {
            $this->changes->record(self::LOG, $model, $staff, 'updated', 'Kode promo diubah', $model->code, $changes, $model->hotel_id);
        }

        return redirect()->route('admin.promo-codes.edit', ['promoCode' => $model->id])->with('status', 'Kode promo disimpan.');
    }

    public function destroy(Request $request, int $promoCode): RedirectResponse
    {
        $model = $this->code($this->hotel($request), $promoCode);

        abort_unless($this->canEdit($this->staff($request), $model), 403, 'Kode promo untuk semua hotel hanya bisa diubah super admin.');

        // Potongan booking merujuk kodenya, juga booking yang sudah kedaluwarsa, jadi kode itu tetap disimpan.
        if ($model->bookingDiscounts()->exists()) {
            return redirect()->route('admin.promo-codes.edit', ['promoCode' => $model->id])
                ->with('error', 'Kode '.$model->code.' sudah dipakai booking, jadi tidak bisa dihapus. Nonaktifkan saja supaya tidak bisa dipakai lagi.');
        }

        $model->delete();
        $this->changes->record(self::LOG, $model, $this->staff($request), 'deleted', 'Kode promo dihapus', $model->code, [], $model->hotel_id);

        return redirect()->route('admin.promo-codes.index')->with('status', 'Kode promo '.$model->code.' dihapus.');
    }

    /**
     * Nilai kode yang dibandingkan untuk jejak perubahan, sudah dalam bentuk yang dibaca staf.
     *
     * @return array{code: string, scope: string, description: string|null, discount: string, min_spend: string|null,
     *     period: string, quota: string, per_member: string, active: bool}
     */
    private static function snapshot(PromoCode $code): array
    {
        return [
            'code' => $code->code,
            'scope' => $code->hotel_id === null ? 'Semua hotel' : (string) Hotel::query()->whereKey($code->hotel_id)->value('name'),
            'description' => $code->description,
            'discount' => $code->discountLabel(),
            'min_spend' => $code->min_spend === null ? null : Money::rupiah($code->min_spend),
            'period' => $code->starts_on->translatedFormat('j M Y').' – '.$code->ends_on->translatedFormat('j M Y'),
            'quota' => $code->quota === null ? 'Tanpa batas' : number_format($code->quota, 0, ',', '.'),
            'per_member' => $code->per_member_limit.' kali',
            'active' => $code->is_active,
        ];
    }

    /**
     * @return array<string, string|Closure(string|bool|null): string>
     */
    private static function labels(): array
    {
        return [
            'code' => 'Kode',
            'scope' => 'Berlaku di',
            'description' => 'Keterangan',
            'discount' => 'Potongan',
            'min_spend' => 'Minimal transaksi',
            'period' => 'Masa berlaku',
            'quota' => 'Kuota',
            'per_member' => 'Batas per member',
            'active' => static fn (string|bool|null $on): string => $on === true ? 'Diaktifkan' : 'Dinonaktifkan',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Hotel $hotel, Staff $staff, ?PromoCode $model = null): array
    {
        $percent = $request->input('discount_type') === PromoDiscountType::Percent->value;
        $used = $model !== null && $model->bookingDiscounts()->exists();
        $maxAmount = Money::rupiah(self::MAX_AMOUNT);

        // Kode dicocokkan tanpa spasi dan dalam huruf besar, sama dengan saat checkout. Angka boleh diketik dengan "Rp",
        // pemisah ribuan, atau tanda persen.
        $request->merge(['code' => PromoCode::normalize($request->input('code'))]);
        foreach (['discount_value', 'max_discount', 'min_spend', 'quota'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => rtrim((string) Money::input($value), '%')]);
            }
        }

        /** @var array{code: string, description?: string|null, discount_type: string, discount_value: int|string, max_discount?: int|string|null, min_spend?: int|string|null, starts_on: string, ends_on: string, quota?: int|string|null, per_member_limit: int|string, scope?: string|null} $data */
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:'.PromoCode::CODE_PATTERN, Rule::unique('promo_codes', 'code')->ignore($model?->id),
                ...($used ? [Rule::in([$model->code])] : [])],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION],
            'discount_type' => ['required', Rule::enum(PromoDiscountType::class)],
            'discount_value' => ['required', 'integer', 'between:1,'.($percent ? self::MAX_PERCENT : self::MAX_AMOUNT)],
            'max_discount' => $percent ? ['nullable', 'integer', 'between:1,'.self::MAX_AMOUNT] : ['nullable'],
            'min_spend' => ['nullable', 'integer', 'between:1,'.self::MAX_AMOUNT, self::minSpendRule($request, $percent)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'quota' => ['nullable', 'integer', 'between:1,'.self::MAX_QUOTA],
            'per_member_limit' => ['required', 'integer', 'between:1,'.self::MAX_PER_MEMBER],
            'scope' => ['nullable', Rule::in(['hotel', 'all'])],
        ], [
            'code.regex' => 'Kode hanya boleh berisi huruf, angka, dan tanda hubung, 3 sampai 30 karakter.',
            'code.unique' => 'Kode ini sudah dipakai kode promo lain.',
            'code.in' => 'Kode yang sudah dipakai booking tidak bisa diganti.',
            'discount_value.between' => $percent ? 'Potongan persen harus antara 1 dan '.self::MAX_PERCENT.'.' : 'Potongan harus antara Rp1 dan '.$maxAmount.'.',
            'max_discount.between' => 'Batas potongan harus antara Rp1 dan '.$maxAmount.'.',
            'min_spend.between' => 'Minimal transaksi harus antara Rp1 dan '.$maxAmount.'.',
            'ends_on.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.',
            'quota.between' => 'Kuota harus antara 1 dan '.number_format(self::MAX_QUOTA, 0, ',', '.').'.',
            'per_member_limit.between' => 'Batas per member harus antara 1 dan '.self::MAX_PER_MEMBER.'.',
        ], [
            'code' => 'kode', 'description' => 'keterangan', 'discount_type' => 'jenis potongan', 'discount_value' => 'potongan',
            'max_discount' => 'batas potongan', 'min_spend' => 'minimal transaksi', 'starts_on' => 'tanggal mulai',
            'ends_on' => 'tanggal berakhir', 'quota' => 'kuota', 'per_member_limit' => 'batas per member',
        ]);

        return [
            // Hanya super admin yang bisa memilih "semua hotel"; kode staf hotel selalu milik hotel aktifnya.
            'hotel_id' => $staff->isSuperAdmin() && ($data['scope'] ?? null) === 'all' ? null : $hotel->id,
            'code' => $data['code'],
            'description' => $data['description'] ?? null,
            'discount_type' => PromoDiscountType::from($data['discount_type']),
            'discount_value' => (int) $data['discount_value'],
            // Batas potongan hanya berlaku untuk potongan persen.
            'max_discount' => $percent && isset($data['max_discount']) ? (int) $data['max_discount'] : null,
            'min_spend' => isset($data['min_spend']) ? (int) $data['min_spend'] : null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'quota' => isset($data['quota']) ? (int) $data['quota'] : null,
            'per_member_limit' => (int) $data['per_member_limit'],
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * Potongan nominal harus lebih kecil dari minimal transaksi. Potongan tidak boleh menghabiskan seluruh pesanan (K-15),
     * jadi tanpa aturan ini kode akan ditolak saat checkout untuk pesanan sebesar minimal transaksinya.
     */
    private static function minSpendRule(Request $request, bool $percent): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($request, $percent): void {
            $discount = $request->input('discount_value');

            if (! $percent && is_numeric($value) && is_numeric($discount) && (int) $discount >= (int) $value) {
                $fail('Minimal transaksi harus lebih besar dari potongannya, karena potongan tidak boleh menghabiskan seluruh pesanan.');
            }
        };
    }

    /**
     * Kode untuk semua hotel hanya bisa diubah super admin.
     */
    private function canEdit(Staff $staff, PromoCode $code): bool
    {
        return $code->hotel_id !== null || $staff->isSuperAdmin();
    }

    /**
     * Kode hotel aktif dan kode yang berlaku di semua hotel.
     *
     * @return Builder<PromoCode>
     */
    private function visible(Hotel $hotel): Builder
    {
        return PromoCode::query()->where(fn (Builder $query) => $query->where('hotel_id', $hotel->id)->orWhereNull('hotel_id'));
    }

    private function code(Hotel $hotel, int $id): PromoCode
    {
        return $this->visible($hotel)->findOrFail($id);
    }

    private function staff(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }

    private function hotel(Request $request): Hotel
    {
        $hotel = $this->activeHotel->for($this->staff($request));

        abort_if($hotel === null, 403, 'Akun Anda belum ditugaskan ke hotel mana pun.');

        return $hotel;
    }
}
