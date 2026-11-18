<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Member\Member;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Halaman status booking (matriks fitur C-13): menunggu pembayaran, lunas, kedaluwarsa, atau gagal. Hanya pemilik
 * booking yang bisa membukanya, dan hanya di situs hotel booking itu; selain itu dijawab 404.
 */
final class BookingController extends Controller
{
    public function show(Request $request, CurrentHotel $currentHotel, string $code): View
    {
        /** @var Member $member */
        $member = $request->user('member');

        $booking = Booking::query()
            ->where('code', $code)
            ->where('hotel_id', $currentHotel->require()->id)
            ->where('member_id', $member->id)
            ->with(['rooms', 'payments', 'discounts.promoCode'])
            ->first();

        abort_if($booking === null, 404);

        return view('booking.show', [
            'booking' => $booking,
            'payment' => $booking->payments
                ->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Pending && $payment->checkout_url !== null)
                ->sortByDesc('id')
                ->first(),
        ]);
    }
}
