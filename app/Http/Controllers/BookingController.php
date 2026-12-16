<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingNotifier;
use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Member\Member;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Riwayat dan status booking milik member yang sedang masuk (matriks fitur B-09, C-13, C-14).
 */
final class BookingController extends Controller
{
    /**
     * Riwayat booking di semua hotel, terbaru lebih dulu, di situs grup maupun situs hotel. Setiap booking ditautkan
     * ke halaman statusnya di situs hotelnya.
     */
    public function index(Request $request): View
    {
        /** @var Member $member */
        $member = $request->user('member');

        return view('booking.index', [
            'bookings' => Booking::query()
                ->where('member_id', $member->id)
                ->with(['hotel.domains', 'rooms', 'payments'])
                ->latest('id')
                ->paginate(10),
        ]);
    }

    /**
     * Status satu booking. Hanya pemilik booking yang bisa membukanya, dan hanya di situs hotel booking itu; selain
     * itu dijawab 404.
     */
    public function show(Request $request, CurrentHotel $currentHotel, BookingNotifier $notifier, string $code): View
    {
        /** @var Member $member */
        $member = $request->user('member');

        $booking = Booking::query()
            ->where('code', $code)
            ->where('hotel_id', $currentHotel->require()->id)
            ->where('member_id', $member->id)
            ->with(['hotel.domains', 'rooms', 'payments', 'discounts.promoCode', 'review'])
            ->first();

        abort_if($booking === null, 404);

        return view('booking.show', [
            'booking' => $booking,
            'payment' => self::payable($booking),
            'invoiceUrl' => $booking->status === BookingStatus::Paid ? $notifier->invoiceUrl($booking) : null,
            // Setelah menginap: tautan ke formulir ulasan, selama booking ini belum punya ulasan (matriks fitur C-15).
            'reviewUrl' => $booking->isReviewable() && $booking->review === null ? $notifier->reviewUrl($booking) : null,
        ]);
    }

    /**
     * Tagihan yang masih bisa dibayar: menunggu pembayaran, belum lewat batas bayar, dan punya halaman bayar (C-14).
     */
    public static function payable(Booking $booking): ?Payment
    {
        if ($booking->effectiveStatus() !== BookingStatus::Pending) {
            return null;
        }

        return $booking->payments
            ->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Pending && $payment->checkout_url !== null)
            ->sortByDesc('id')
            ->first();
    }
}
