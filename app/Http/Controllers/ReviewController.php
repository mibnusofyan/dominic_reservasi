<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Formulir ulasan dari tautan undangan (matriks fitur C-15, D-07). Alamatnya bertanda tangan (signed:relative), jadi
 * bisa diisi tanpa masuk, dan kode booking saja tidak cukup untuk membukanya. Hanya untuk booking lunas yang tanggal
 * check-out-nya sudah lewat, di situs hotel booking itu; satu ulasan per booking. Ulasan menunggu moderasi sebelum tampil.
 */
final class ReviewController extends Controller
{
    public function create(CurrentHotel $currentHotel, string $code): View
    {
        $booking = $this->booking($currentHotel, $code);

        return view('review.create', ['booking' => $booking, 'review' => $booking->review]);
    }

    public function store(Request $request, CurrentHotel $currentHotel, string $code): RedirectResponse
    {
        $booking = $this->booking($currentHotel, $code);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:'.(int) config('booking.max_review_comment')],
        ]);

        try {
            // Ulasan atas nama pemilik booking: tautannya hanya dikirim kepadanya, atau dibuka dari halaman bookingnya.
            Review::query()->create([
                'booking_id' => $booking->id,
                'member_id' => $booking->member_id,
                'hotel_id' => $booking->hotel_id,
                'rating' => (int) $data['rating'],
                'comment' => $data['comment'] ?? null,
                'status' => ReviewStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Satu ulasan per booking: kiriman berikutnya, misalnya tombol yang ditekan dua kali, tidak mengubah yang pertama.
        }

        return redirect()->to($request->fullUrl())->with('status', __('site.review.thanks'));
    }

    private function booking(CurrentHotel $currentHotel, string $code): Booking
    {
        $booking = Booking::query()
            ->where('code', $code)
            ->where('hotel_id', $currentHotel->require()->id)
            ->with(['hotel', 'rooms', 'review'])
            ->first();

        abort_if($booking === null || ! $booking->isReviewable(), 404);

        return $booking;
    }
}
