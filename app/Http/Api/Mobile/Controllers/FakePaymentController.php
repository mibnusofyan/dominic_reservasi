<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\SettleBooking;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Halaman bayar tiruan untuk booking aplikasi, hanya untuk lokal dan tes (config/payment.php), pengganti halaman bayar
 * Doku. Alamatnya bertanda tangan (AppLinks::fakePaymentUrl), karena dibuka di browser HP tanpa sesi situs. Menandai
 * tagihan lunas atau gagal lewat SettleBooking, lalu kembali ke /mobile/return/{code} seperti setelah membayar di Doku.
 * Di produksi, dan bila pembayaran tiruan tidak dipakai, dijawab 404.
 */
final class FakePaymentController
{
    public function show(string $invoice): Response
    {
        $payment = self::payment($invoice);

        return response()
            ->view('mobile.fake-payment', [
                'payment' => $payment,
                'booking' => $payment->booking,
                'action' => URL::temporarySignedRoute(
                    'mobile.payments.fake.store',
                    $payment->expires_at ?? now()->addHour(),
                    ['invoice' => $invoice],
                    absolute: false,
                ),
                'returnUrl' => route('mobile.return', ['code' => $payment->booking->code], false),
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, SettleBooking $settle, string $invoice): RedirectResponse
    {
        $payment = self::payment($invoice);

        if ($request->input('result') === 'paid') {
            $settle->paid($payment, $payment->amount, 'fake');
        } else {
            $settle->failed($payment);
        }

        return redirect()->to(route('mobile.return', ['code' => $payment->booking->code], false));
    }

    private static function payment(string $invoice): Payment
    {
        abort_unless(config('payment.gateway') === 'fake' && ! app()->isProduction(), 404);

        $payment = Payment::query()
            ->where('invoice_number', $invoice)
            ->where('gateway', GatewayCode::Fake)
            ->whereHas('booking', fn (Builder $query): Builder => $query->where('source', BookingSource::Mobile))
            ->with('booking')
            ->first();

        abort_if($payment === null || ! $payment->booking instanceof Booking, 404);

        return $payment;
    }
}
