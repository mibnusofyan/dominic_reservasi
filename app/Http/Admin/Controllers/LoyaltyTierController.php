<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Promotion\Discounts;
use App\Domain\Promotion\LoyaltyTier;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\ChangeLog;
use App\Support\Money;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Aturan diskon tamu berulang (matriks fitur B-12 dan E-17, pengganti poin; MATRIKS-FITUR.md Lampiran A.7): setelah
 * berapa kali menginap lunas, berapa persen potongannya, dan batasnya. Aturan ini berlaku untuk seluruh grup, jadi hanya
 * super admin yang mengelolanya (gate loyalty-tiers.manage, AppServiceProvider). Perubahan langsung dipakai checkout.
 */
final class LoyaltyTierController extends Controller
{
    public const int MAX_STAYS = 1000;

    public const int MAX_PERCENT = 99;

    /** Log jejak perubahan tingkat diskon (E-26): potongannya ikut menentukan harga. */
    public const string LOG = 'loyalty-tiers';

    public function __construct(private readonly ChangeLog $changes) {}

    public function index(): View
    {
        $tiers = LoyaltyTier::query()->orderBy('min_paid_stays')->get();

        return view('admin.loyalty-tiers.index', [
            'tiers' => $tiers,
            'reached' => self::reached($tiers),
            'history' => $this->changes->latest(self::LOG),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tier = LoyaltyTier::query()->create($this->validated($request, 'create'));
        $created = self::snapshot($tier);
        $this->changes->record(self::LOG, $tier, self::staff($request), 'created', 'Tingkat diskon ditambahkan', self::label($tier),
            ['Potongan: '.$created['percent'], 'Batas potongan: '.$created['max'], $tier->is_active ? 'Aktif' : 'Nonaktif']);

        return redirect()->route('admin.loyalty-tiers.index')
            ->with('status', 'Tingkat diskon setelah '.$tier->min_paid_stays.' kali menginap ditambahkan.');
    }

    public function update(Request $request, int $tier): RedirectResponse
    {
        $model = LoyaltyTier::query()->findOrFail($tier);
        $before = self::snapshot($model);
        // Setiap tingkat punya formulirnya sendiri, jadi galatnya disimpan per tingkat.
        $model->update($this->validated($request, 'tier-'.$model->id, $model));

        $changes = ChangeLog::changes($before, self::snapshot($model), self::labels());
        if ($changes !== []) {
            $this->changes->record(self::LOG, $model, self::staff($request), 'updated', 'Tingkat diskon diubah', self::label($model), $changes);
        }

        return redirect()->route('admin.loyalty-tiers.index')->with('status', 'Tingkat diskon disimpan.');
    }

    public function destroy(Request $request, int $tier): RedirectResponse
    {
        $model = LoyaltyTier::query()->findOrFail($tier);
        // Potongan booking menyimpan label dan nominalnya sendiri, jadi tingkat yang sudah pernah dipakai boleh dihapus.
        $model->delete();
        $this->changes->record(self::LOG, $model, self::staff($request), 'deleted', 'Tingkat diskon dihapus', self::label($model));

        return redirect()->route('admin.loyalty-tiers.index')
            ->with('status', 'Tingkat diskon setelah '.$model->min_paid_stays.' kali menginap dihapus.');
    }

    private static function label(LoyaltyTier $tier): string
    {
        return 'Setelah '.$tier->min_paid_stays.' kali menginap';
    }

    /**
     * @return array{stays: string, percent: string, max: string, active: bool}
     */
    private static function snapshot(LoyaltyTier $tier): array
    {
        return [
            'stays' => $tier->min_paid_stays.' kali menginap',
            'percent' => $tier->discount_percent.'%',
            'max' => $tier->max_discount === null ? 'Tanpa batas' : Money::rupiah($tier->max_discount),
            'active' => $tier->is_active,
        ];
    }

    /**
     * @return array<string, string|Closure(string|bool|null): string>
     */
    private static function labels(): array
    {
        return [
            'stays' => 'Setelah',
            'percent' => 'Potongan',
            'max' => 'Batas potongan',
            'active' => static fn (string|bool|null $on): string => $on === true ? 'Diaktifkan' : 'Dinonaktifkan',
        ];
    }

    private static function staff(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }

    /**
     * @return array{min_paid_stays: int, discount_percent: int, max_discount: int|null, is_active: bool}
     */
    private function validated(Request $request, string $bag, ?LoyaltyTier $ignore = null): array
    {
        $max = $request->input('max_discount');
        if (is_string($max)) {
            $request->merge(['max_discount' => Money::input($max)]);
        }

        /** @var array{min_paid_stays: int|string, discount_percent: int|string, max_discount?: int|string|null} $data */
        $data = $request->validateWithBag($bag, [
            'min_paid_stays' => ['required', 'integer', 'between:1,'.self::MAX_STAYS, Rule::unique('loyalty_tiers', 'min_paid_stays')->ignore($ignore?->id)],
            'discount_percent' => ['required', 'integer', 'between:1,'.self::MAX_PERCENT],
            'max_discount' => ['nullable', 'integer', 'between:1,'.PromoCodeController::MAX_AMOUNT],
        ], [
            'min_paid_stays.unique' => 'Sudah ada tingkat untuk jumlah menginap itu.',
            'min_paid_stays.between' => 'Jumlah menginap harus antara 1 dan '.number_format(self::MAX_STAYS, 0, ',', '.').'.',
            'discount_percent.between' => 'Potongan harus antara 1 dan '.self::MAX_PERCENT.' persen.',
            'max_discount.between' => 'Batas potongan harus antara Rp1 dan '.Money::rupiah(PromoCodeController::MAX_AMOUNT).'.',
        ], ['min_paid_stays' => 'jumlah menginap', 'discount_percent' => 'potongan', 'max_discount' => 'batas potongan']);

        return [
            'min_paid_stays' => (int) $data['min_paid_stays'],
            'discount_percent' => (int) $data['discount_percent'],
            'max_discount' => isset($data['max_discount']) ? (int) $data['max_discount'] : null,
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * Jumlah member yang sudah mencapai setiap tingkat, dengan hitungan menginap yang sama seperti saat checkout.
     *
     * @param  Collection<int, LoyaltyTier>  $tiers
     * @return array<int, int> jumlah member per ID tingkat
     */
    private static function reached(Collection $tiers): array
    {
        if ($tiers->isEmpty()) {
            return [];
        }

        $perMember = Discounts::paidStays()->selectRaw('member_id, COUNT(*) AS stays')->groupBy('member_id');
        /** @var array<int, int> $membersByStays jumlah member per jumlah menginap */
        $membersByStays = DB::query()->fromSub($perMember, 'stays_per_member')
            ->selectRaw('stays, COUNT(*) AS members')
            ->groupBy('stays')
            ->pluck('members', 'stays')
            ->map(fn (mixed $members): int => (int) $members)
            ->all();

        return $tiers->mapWithKeys(fn (LoyaltyTier $tier): array => [
            $tier->id => array_sum(array_filter($membersByStays, fn (int $stays): bool => $stays >= $tier->min_paid_stays, ARRAY_FILTER_USE_KEY)),
        ])->all();
    }
}
