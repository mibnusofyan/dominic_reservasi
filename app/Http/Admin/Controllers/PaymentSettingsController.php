<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentSettingsHistory;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Biaya admin dan batas bayar akun Doku (matriks fitur E-23, C-12), khusus super admin (gate payment-settings.manage).
 * Checkout memakai akun aktif khusus hotel lebih dulu, lalu akun untuk semua hotel (PaymentTerms). Perubahan hanya
 * berlaku untuk booking baru, karena booking menyimpan biaya dan batas bayarnya sendiri.
 *
 * Kredensial tidak pernah ditampilkan atau diubah di sini: client ID dan secret key tersimpan terenkripsi, dan
 * penggantiannya diatur bersama sambungan Doku, tempat keduanya bisa diuji. Akun juga tidak bisa dinonaktifkan di sini,
 * karena tanpa akun aktif checkout memakai biaya Rp0 dan batas bayar bawaan.
 */
final class PaymentSettingsController extends Controller
{
    /** Penangkal salah ketik: di data lama biaya admin paling tinggi Rp5.000. */
    public const int MAX_FEE = 100_000;

    public const int MIN_DUE_MINUTES = 10;

    /** 24 jam. Batas bayar juga lamanya kamar ditahan untuk booking yang menunggu bayar. */
    public const int MAX_DUE_MINUTES = 1440;

    public function __construct(private readonly PaymentSettingsHistory $history) {}

    /**
     * Akun untuk semua hotel lebih dulu, lalu akun khusus hotel.
     */
    public function index(): View
    {
        return view('admin.payment-settings.index', [
            'accounts' => $this->accounts()->with('hotel')->orderByRaw('hotel_id IS NOT NULL')->orderBy('hotel_id')->orderBy('id')->get(),
            'history' => $this->history->latest(),
            'defaultDueMinutes' => (int) config('payment.default_due_minutes'),
        ]);
    }

    /**
     * Menyimpan biaya admin dan batas bayar satu akun, lalu mencatat perubahannya.
     */
    public function update(Request $request, int $account): RedirectResponse
    {
        $model = $this->accounts()->findOrFail($account);
        $fee = $request->input('fee');
        if (is_string($fee)) {
            $request->merge(['fee' => Money::input($fee)]);
        }

        // Setiap akun punya formulirnya sendiri, jadi galatnya disimpan per akun.
        /** @var array{fee: int|string, due_minutes: int|string} $data */
        $data = $request->validateWithBag('account-'.$model->id, [
            'fee' => ['required', 'integer', 'between:0,'.self::MAX_FEE],
            'due_minutes' => ['required', 'integer', 'between:'.self::MIN_DUE_MINUTES.','.self::MAX_DUE_MINUTES],
        ], [
            'fee.between' => 'Biaya admin harus antara Rp0 dan '.Money::rupiah(self::MAX_FEE).'.',
            'due_minutes.between' => 'Batas bayar harus antara '.self::MIN_DUE_MINUTES.' dan '.number_format(self::MAX_DUE_MINUTES, 0, ',', '.').' menit.',
        ], ['fee' => 'biaya admin', 'due_minutes' => 'batas bayar']);

        $fee = (int) $data['fee'];
        $due = (int) $data['due_minutes'];
        $changes = array_values(array_filter([
            $model->fee !== $fee ? 'Biaya admin: '.Money::rupiah($model->fee).' → '.Money::rupiah($fee) : null,
            $model->due_minutes !== $due ? 'Batas bayar: '.$model->due_minutes.' → '.$due.' menit' : null,
        ]));

        if ($changes !== []) {
            $model->update(['fee' => $fee, 'due_minutes' => $due]);
            $this->history->record($model, $this->actor($request), $changes);
        }

        return redirect()->route('admin.payment-settings.index')->withFragment('akun-'.$model->id)
            ->with('status', 'Pengaturan pembayaran disimpan. Perubahan berlaku untuk booking baru.');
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
