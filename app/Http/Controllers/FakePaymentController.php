<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Booking\SettleBooking;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Member\Member;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Halaman bayar tiruan untuk lokal dan tes (config/payment.php). Menandai tagihan lunas atau gagal lewat
 * SettleBooking, lalu kembali ke halaman status booking seperti setelah membayar di Doku. Di produksi, dan bila
 * pembayaran tiruan tidak dipakai, halaman ini dijawab 404.
 */
final class FakePaymentController extends Controller
{
    public function show(Request $request, CurrentHotel $currentHotel, string $invoice): View
    {
        $payment = $this->payment($request, $currentHotel, $invoice);

        return view('booking.fake-payment', ['payment' => $payment, 'booking' => $payment->booking]);
    }

    public function store(Request $request, CurrentHotel $currentHotel, SettleBooking $settle, string $invoice): RedirectResponse
    {
        $payment = $this->payment($request, $currentHotel, $invoice);

        if ($request->input('result') === 'paid') {
            $settle->paid($payment, $payment->amount, 'fake');
        } else {
            $settle->failed($payment);
        }

        return redirect()->route('bookings.show', ['code' => $payment->booking->code]);
    }

    private function payment(Request $request, CurrentHotel $currentHotel, string $invoice): Payment
    {
        abort_unless(config('payment.gateway') === 'fake' && ! app()->isProduction(), 404);

        /** @var Member $member */
        $member = $request->user('member');
        $hotelId = $currentHotel->require()->id;

        $payment = Payment::query()
            ->where('invoice_number', $invoice)
            ->where('gateway', GatewayCode::Fake)
            ->whereHas('booking', fn ($query) => $query->where('member_id', $member->id)->where('hotel_id', $hotelId))
            ->with('booking')
            ->first();

        abort_if($payment === null, 404);

        return $payment;
    }
}
