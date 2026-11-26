<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Payment\Doku\DokuCredentialCheck;
use App\Domain\Payment\Doku\DokuCredentials;
use App\Domain\Payment\Doku\DokuCredentialVerdict;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentSettingsEvent;
use App\Domain\Payment\PaymentSettingsHistory;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Akun Doku (matriks fitur E-23, C-12), khusus super admin (gate payment-settings.manage): biaya admin dan batas bayar,
 * kredensial, dan akun khusus hotel. Checkout memakai akun aktif khusus hotel lebih dulu, lalu akun untuk semua hotel
 * (PaymentTerms). Perubahan biaya dan batas bayar hanya berlaku untuk booking baru, karena booking menyimpan biaya dan
 * batas bayarnya sendiri.
 *
 * Kredensial tidak pernah ditampilkan: client ID dan secret key tersimpan terenkripsi, dan hanya bisa diganti. Kredensial
 * baru dicoba ke Doku dulu (DokuCredentialCheck), dan hanya disimpan bila Doku menerimanya. Akun untuk semua hotel tidak
 * bisa dinonaktifkan, karena tanpa akun aktif checkout memakai biaya Rp0 dan batas bayar bawaan.
 */
final class PaymentSettingsController extends Controller
{
    /** Penangkal salah ketik: di data lama biaya admin paling tinggi Rp5.000. */
    public const int MAX_FEE = 100_000;

    public const int MIN_DUE_MINUTES = 10;

    /** 24 jam. Batas bayar juga lamanya kamar ditahan untuk booking yang menunggu bayar. */
    public const int MAX_DUE_MINUTES = 1440;

    private const array ATTRIBUTES = [
        'fee' => 'biaya admin',
        'due_minutes' => 'batas bayar',
        'client_id' => 'Client ID',
        'secret_key' => 'secret key',
        'hotel_id' => 'hotel',
    ];

    public function __construct(
        private readonly PaymentSettingsHistory $history,
        private readonly DokuCredentialCheck $check,
    ) {}

    /**
     * Akun untuk semua hotel lebih dulu, lalu akun khusus hotel.
     */
    public function index(): View
    {
        $accounts = $this->accounts()->with('hotel')->orderByRaw('hotel_id IS NOT NULL')->orderBy('hotel_id')->orderBy('id')->get();

        return view('admin.payment-settings.index', [
            'accounts' => $accounts,
            'history' => $this->history->latest(),
            'lastCredentialChanges' => $this->history->lastCredentialChanges(),
            'defaultDueMinutes' => (int) config('payment.default_due_minutes'),
            // Akun baru hanya untuk hotel yang belum punya akun Doku, dan untuk semua hotel bila akun itu belum ada.
            'hasGroupAccount' => $accounts->contains(static fn (PaymentAccount $account): bool => $account->hotel_id === null),
            'hotelsWithoutAccount' => Hotel::query()->whereNotIn('id', $accounts->pluck('hotel_id')->filter()->all())->orderBy('name')->get(['id', 'name', 'is_active']),
            'checksSandbox' => ! app()->isProduction(),
        ]);
    }

    /**
     * Menyimpan biaya admin dan batas bayar satu akun, lalu mencatat perubahannya.
     */
    public function update(Request $request, int $account): RedirectResponse
    {
        $model = $this->accounts()->findOrFail($account);
        $this->normalizeFee($request);

        // Setiap akun punya formulirnya sendiri, jadi galatnya disimpan per akun.
        /** @var array{fee: int|string, due_minutes: int|string} $data */
        $data = $request->validateWithBag('account-'.$model->id, self::termsRules(), self::termsMessages(), self::ATTRIBUTES);

        $fee = (int) $data['fee'];
        $due = (int) $data['due_minutes'];
        $changes = array_values(array_filter([
            $model->fee !== $fee ? 'Biaya admin: '.Money::rupiah($model->fee).' → '.Money::rupiah($fee) : null,
            $model->due_minutes !== $due ? 'Batas bayar: '.$model->due_minutes.' → '.$due.' menit' : null,
        ]));

        if ($changes !== []) {
            $actor = $this->actor($request);
            DB::transaction(function () use ($model, $fee, $due, $actor, $changes): void {
                $model->update(['fee' => $fee, 'due_minutes' => $due]);
                $this->history->record($model, $actor, $changes);
            });
        }

        return $this->backTo($model)->with('status', 'Pengaturan pembayaran disimpan. Perubahan berlaku untuk booking baru.');
    }

    /**
     * Akun baru: akun khusus untuk hotel yang belum punya akun Doku, atau akun untuk semua hotel bila belum ada.
     * Disimpan hanya bila Doku menerima kredensialnya.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->normalizeFee($request);
        $bag = 'new-account';

        /** @var array{hotel_id?: int|string|null, client_id: string, secret_key: string, fee: int|string, due_minutes: int|string} $data */
        $data = $request->validateWithBag($bag, [
            'hotel_id' => ['nullable', 'integer', Rule::exists('hotels', 'id')->withoutTrashed()],
            ...self::credentialRules(),
            ...self::termsRules(),
        ], self::termsMessages(), self::ATTRIBUTES);

        $hotelId = isset($data['hotel_id']) ? (int) $data['hotel_id'] : null;
        $taken = $this->accounts()->when($hotelId === null, static fn (Builder $query) => $query->whereNull('hotel_id'), static fn (Builder $query) => $query->where('hotel_id', $hotelId))->exists();

        if ($taken) {
            return $this->rejected($request, null, $bag, 'hotel_id', $hotelId === null
                ? 'Akun untuk semua hotel sudah ada. Ganti kredensialnya di kartu akunnya.'
                : 'Hotel ini sudah punya akun Doku. Ganti kredensialnya di kartu akunnya.');
        }

        $verdict = $this->check->check(new DokuCredentials($data['client_id'], $data['secret_key']));

        if ($verdict !== DokuCredentialVerdict::Accepted) {
            return $this->rejected($request, null, $bag, $verdict->field() ?? 'credentials', $verdict->message());
        }

        $fee = (int) $data['fee'];
        $due = (int) $data['due_minutes'];
        $actor = $this->actor($request);

        // Akun dan jejaknya ditulis bersama: tidak ada akun tanpa catatan siapa yang menambahkannya.
        $model = DB::transaction(function () use ($data, $hotelId, $fee, $due, $actor): PaymentAccount {
            $account = PaymentAccount::query()->create([
                'gateway' => GatewayCode::Doku,
                'hotel_id' => $hotelId,
                'client_id' => $data['client_id'],
                'secret_key' => $data['secret_key'],
                'fee' => $fee,
                'due_minutes' => $due,
                'is_active' => true,
            ]);
            $this->history->record($account, $actor, ['Biaya admin: '.Money::rupiah($fee), 'Batas bayar: '.$due.' menit'], PaymentSettingsEvent::Created);

            return $account;
        });

        return $this->backTo($model)->with('status', 'Akun Doku ditambahkan. Kredensialnya diterima Doku.');
    }

    /**
     * Mengganti client ID dan secret key satu akun, hanya bila Doku menerima pasangan yang baru. Tagihan yang masih
     * menunggu ditanyakan dengan kredensial ini juga, jadi kredensialnya dari akun Doku yang sama.
     */
    public function credentials(Request $request, int $account): RedirectResponse
    {
        $model = $this->accounts()->findOrFail($account);
        $bag = 'credentials-'.$model->id;

        /** @var array{client_id: string, secret_key: string} $data */
        $data = $request->validateWithBag($bag, self::credentialRules(), [], self::ATTRIBUTES);
        $verdict = $this->check->check(new DokuCredentials($data['client_id'], $data['secret_key'], $model->id));

        if ($verdict !== DokuCredentialVerdict::Accepted) {
            return $this->rejected($request, $model, $bag, $verdict->field() ?? 'credentials', $verdict->message());
        }

        $replaced = array_values(array_filter([
            hash_equals($model->client_id, $data['client_id']) ? null : 'Client ID',
            hash_equals($model->secret_key, $data['secret_key']) ? null : 'secret key',
        ]));

        if ($replaced === []) {
            return $this->backTo($model)->with('status', 'Kredensial ini diterima Doku dan sama dengan yang tersimpan, jadi tidak ada yang diubah.');
        }

        $actor = $this->actor($request);
        DB::transaction(function () use ($model, $data, $actor, $replaced): void {
            $model->update(['client_id' => $data['client_id'], 'secret_key' => $data['secret_key']]);
            $this->history->record($model, $actor, [ucfirst(implode(' dan ', $replaced)).' diganti'], PaymentSettingsEvent::CredentialsReplaced);
        });

        return $this->backTo($model)->with('status', 'Kredensial Doku diganti. Doku menerimanya.');
    }

    /**
     * Menonaktifkan atau mengaktifkan akun khusus hotel. Hotel yang akunnya nonaktif memakai akun untuk semua hotel,
     * jadi akun itu harus ada dan aktif. Tagihan yang sudah dibuat tetap ditanyakan dengan akun pembuatnya.
     */
    public function status(Request $request, int $account): RedirectResponse
    {
        $model = $this->accounts()->whereNotNull('hotel_id')->findOrFail($account);
        $active = $request->boolean('active');

        if (! $active && ! $this->accounts()->whereNull('hotel_id')->where('is_active', true)->exists()) {
            return $this->backTo($model)->withErrors(
                ['active' => 'Akun ini tidak bisa dinonaktifkan, karena belum ada akun aktif untuk semua hotel. Tanpa akun itu, hotelnya tidak bisa menerima pembayaran.'],
                'status-'.$model->id,
            );
        }

        if ($model->is_active !== $active) {
            $actor = $this->actor($request);
            DB::transaction(function () use ($model, $active, $actor): void {
                $model->update(['is_active' => $active]);
                $this->history->record($model, $actor, [], $active ? PaymentSettingsEvent::Activated : PaymentSettingsEvent::Deactivated);
            });
        }

        return $this->backTo($model)->with('status', $active
            ? 'Akun Doku diaktifkan. Checkout hotelnya memakai akun ini lagi.'
            : 'Akun Doku dinonaktifkan. Hotelnya kembali memakai akun untuk semua hotel.');
    }

    /**
     * @return array<string, list<string>>
     */
    private static function termsRules(): array
    {
        return [
            'fee' => ['required', 'integer', 'between:0,'.self::MAX_FEE],
            'due_minutes' => ['required', 'integer', 'between:'.self::MIN_DUE_MINUTES.','.self::MAX_DUE_MINUTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function termsMessages(): array
    {
        return [
            'fee.between' => 'Biaya admin harus antara Rp0 dan '.Money::rupiah(self::MAX_FEE).'.',
            'due_minutes.between' => 'Batas bayar harus antara '.self::MIN_DUE_MINUTES.' dan '.number_format(self::MAX_DUE_MINUTES, 0, ',', '.').' menit.',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private static function credentialRules(): array
    {
        return [
            'client_id' => ['required', 'string', 'max:100'],
            'secret_key' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * Biaya admin boleh diketik dengan titik ribuan atau awalan "Rp".
     */
    private function normalizeFee(Request $request): void
    {
        $fee = $request->input('fee');

        if (is_string($fee)) {
            $request->merge(['fee' => Money::input($fee)]);
        }
    }

    /**
     * Kembali ke formulir dengan pesannya. Secret key tidak pernah dikembalikan ke formulir maupun disimpan di sesi.
     */
    private function rejected(Request $request, ?PaymentAccount $account, string $bag, string $field, string $message): RedirectResponse
    {
        return redirect()->route('admin.payment-settings.index')
            ->withFragment($account === null ? 'akun-baru' : 'akun-'.$account->id)
            ->withErrors([$field => $message], $bag)
            ->withInput($request->except('secret_key'));
    }

    private function backTo(PaymentAccount $account): RedirectResponse
    {
        return redirect()->route('admin.payment-settings.index')->withFragment('akun-'.$account->id);
    }

    /**
     * Hanya akun Doku, karena hanya akun Doku yang menentukan biaya admin dan batas bayar checkout.
     *
     * @return Builder<PaymentAccount>
     */
    private function accounts(): Builder
    {
        return PaymentAccount::query()->where('gateway', GatewayCode::Doku);
    }

    private function actor(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }
}
