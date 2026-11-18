<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookingUnavailable;
use App\Domain\Booking\PickupPoint;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Booking\PriceChanged;
use App\Domain\Booking\Quoter;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedStock;
use App\Domain\Member\Member;
use App\Domain\Payment\PaymentUnavailable;
use App\Domain\Promotion\PromoCode;
use App\Http\Requests\CheckoutRequest;
use App\Support\StaySearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Checkout satu kamar untuk satu masa menginap (matriks fitur C-04, C-06 s.d. C-12; B-08).
 *
 * Halaman checkout menampilkan rincian harga dari server. Member harus masuk dan emailnya terverifikasi (keputusan
 * Fase 4). Booking dibuat dengan harga yang dihitung ulang setelah stok dikunci; bila tagihannya berbeda dari yang
 * ditampilkan, tamu dikembalikan ke rincian baru.
 */
final class CheckoutController extends Controller
{
    public function create(Request $request, CurrentHotel $currentHotel, Quoter $quoter, ExtrabedStock $extrabedStock): View
    {
        $hotel = $currentHotel->require();
        $stay = StaySearch::fromRequest($request);
        abort_if($stay === null, 404);

        $room = $this->room($hotel, $request->query('room'));
        // Ketersediaan satu extrabed menentukan apakah pilihan extrabed ditawarkan, dan berapa paling banyak.
        $extrabedOffer = $room->allows_extrabed ? $extrabedStock->check($hotel->id, $stay, 1) : null;
        $maxExtrabeds = $extrabedOffer !== null && $extrabedOffer->isAvailable()
            ? min((int) config('booking.max_extrabeds'), $extrabedOffer->unitsLeft)
            : 0;
        $extrabeds = StaySearch::number($request->query('extrabeds'), 0, $maxExtrabeds, 0);

        /** @var Member $member */
        $member = $request->user('member');

        return view('booking.checkout', [
            'hotel' => $hotel,
            'room' => $room,
            'stay' => $stay,
            'extrabeds' => $extrabeds,
            'extrabedOffer' => $extrabedOffer,
            'maxExtrabeds' => $maxExtrabeds,
            // Kode promo diperiksa lewat parameter "promo", seperti jumlah extrabed, sehingga rinciannya dihitung ulang.
            'quote' => $quoter->quote($room, $stay, $extrabeds, $member, $request->query('promo')),
            'member' => $member,
        ]);
    }

    public function store(CheckoutRequest $request, CurrentHotel $currentHotel, PlaceBooking $bookings): RedirectResponse
    {
        $hotel = $currentHotel->require();
        $room = $this->room($hotel, (string) $request->validated('room'));
        $stay = $request->stay();
        $extrabeds = (int) $request->validated('extrabeds');
        $promoCode = PromoCode::normalize($request->validated('promo_code'));
        $back = route('checkout.create', ['room' => $room->id] + StaySearch::query($stay) + ['extrabeds' => $extrabeds] + array_filter(['promo' => $promoCode]));

        /** @var Member $member */
        $member = $request->user('member');

        // Halaman checkout menampilkan pengingat verifikasi email beserta tombol kirim ulang.
        if (! $member->hasVerifiedEmail()) {
            return redirect()->to($back);
        }

        $phone = (string) $request->validated('phone');

        try {
            $payment = $bookings->place($member, new BookingRequest(
                hotel: $hotel,
                room: $room,
                stay: $stay,
                extrabeds: $extrabeds,
                // Penjemputan hanya di hotel yang menyediakannya (matriks fitur C-09).
                pickupPoint: $hotel->offers_pickup ? PickupPoint::tryFrom((string) $request->validated('pickup_point')) : null,
                specialRequest: $request->validated('special_request'),
                guestName: (string) $request->validated('guest_name'),
                guestPhone: $phone,
                expectedAmount: (int) $request->validated('expected_amount'),
                promoCode: $promoCode,
            ));
        } catch (PriceChanged) {
            return redirect()->to($back)->withInput()->with('checkout_error', __('site.checkout.price_changed'));
        } catch (BookingUnavailable $exception) {
            // Alasan kode promo ditolak tampil di bawah kolom kode promo, yang dihitung ulang di halaman checkout.
            $message = str_starts_with($exception->reason, 'promo:')
                ? __('site.checkout.promo_rejected')
                : __('site.checkout.unavailable.'.$exception->reason);

            return redirect()->to($back)->withInput()->with('checkout_error', $message);
        } catch (PaymentUnavailable) {
            return redirect()->to($back)->withInput()->with('checkout_error', __('site.checkout.payment_unavailable'));
        }

        // Telepon yang diisi saat checkout ikut disimpan ke profil yang belum punya telepon.
        if ($member->phone === null || $member->phone === '') {
            $member->forceFill(['phone' => $phone])->save();
        }

        return redirect()->away((string) $payment->checkout_url);
    }

    private function room(Hotel $hotel, mixed $id): Room
    {
        $room = is_string($id) && ctype_digit($id)
            ? Room::query()->where('hotel_id', $hotel->id)->where('is_active', true)->with(['media', 'roomType'])->find((int) $id)
            : null;

        abort_if($room === null, 404);

        return $room;
    }
}
