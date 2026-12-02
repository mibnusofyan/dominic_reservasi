<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingUnavailable;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Booking\PriceChanged;
use App\Domain\Booking\Quote;
use App\Domain\Booking\Quoter;
use App\Domain\Payment\PaymentGateway;
use App\Domain\Payment\PaymentUnavailable;
use App\Http\Api\Mobile\Requests\Booking\QuoteRequest;
use App\Http\Api\Mobile\Requests\Booking\StoreBookingRequest;
use App\Http\Api\Mobile\Resources\BookingResource;
use App\Http\Api\Mobile\Resources\QuoteResource;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\ErrorCode;
use Illuminate\Http\JsonResponse;

/**
 * Rincian harga dan pembuatan booking (docs/mobile/KONTRAK-API.md §5.2–§5.3), dengan alur checkout situs
 * (CheckoutController): Quoter untuk rincian, PlaceBooking untuk booking dan tagihannya, dengan asal booking mobile.
 */
final class BookingController
{
    public function __construct(private readonly Quoter $quoter) {}

    /**
     * Rincian harga untuk ditampilkan di checkout. Hanya membaca; kamar yang tidak bisa dipesan tetap dijawab 200 dengan
     * alasannya di problem, seperti halaman checkout situs.
     */
    public function quote(QuoteRequest $request): JsonResponse
    {
        return ApiResponse::ok(QuoteResource::make($this->quoteFor($request)));
    }

    /**
     * Booking yang menunggu pembayaran, beserta alamat halaman bayarnya. Harga dihitung ulang setelah stok dikunci; bila
     * tagihannya berbeda dari expected_amount, booking tidak dibuat (PRICE_CHANGED).
     */
    public function store(StoreBookingRequest $request, PlaceBooking $bookings, PaymentGateway $gateway): JsonResponse
    {
        $member = $request->member();
        $room = $request->room();

        // Situs menampilkan pengingat verifikasi di halaman checkout dan tidak membuat booking.
        if (! $member->hasVerifiedEmail()) {
            throw new ApiError(ErrorCode::EmailNotVerified);
        }

        if (! $gateway->isConfigured($room->hotel_id)) {
            throw new ApiError(ErrorCode::PaymentNotConfigured);
        }

        try {
            $payment = $bookings->place($member, new BookingRequest(
                hotel: $room->hotel,
                room: $room,
                stay: $request->stay(),
                extrabeds: $request->extrabeds(),
                // Penjemputan hanya di hotel yang menyediakannya (matriks fitur C-09); selain itu diabaikan, seperti situs.
                pickupPoint: $room->hotel->offers_pickup ? $request->pickupPoint() : null,
                specialRequest: $request->specialRequest(),
                guestName: $request->guestName(),
                guestPhone: $request->phone(),
                expectedAmount: $request->expectedAmount(),
                promoCode: $request->promoCode(),
                source: BookingSource::Mobile,
            ));
        } catch (PriceChanged) {
            throw new ApiError(ErrorCode::PriceChanged, details: ['quote' => QuoteResource::make($this->quoteFor($request))]);
        } catch (BookingUnavailable $exception) {
            throw $this->unavailable($exception, $request);
        } catch (PaymentUnavailable) {
            // Booking yang tagihannya gagal dibuat sudah ditandai gagal, jadi stoknya kembali.
            throw new ApiError(ErrorCode::PaymentProviderUnavailable);
        }

        // Telepon yang diisi saat checkout ikut disimpan ke profil yang belum punya telepon, seperti situs.
        if ($member->phone === null || $member->phone === '') {
            $member->forceFill(['phone' => $request->phone()])->save();
        }

        /** @var Booking $booking */
        $booking = $payment->booking;
        $booking->load(['hotel', 'rooms.room.media', 'payments', 'nights', 'discounts']);

        return ApiResponse::ok(BookingResource::detail($booking), status: 201);
    }

    private function quoteFor(QuoteRequest $request): Quote
    {
        return $this->quoter->quote($request->room(), $request->stay(), $request->extrabeds(), $request->member(), $request->promoCode());
    }

    /**
     * Alasan kamar, extrabed, atau kode promo tidak bisa dipesan, sama dengan Quote::problem() dan PromoCheck.
     */
    private function unavailable(BookingUnavailable $exception, QuoteRequest $request): ApiError
    {
        $reason = $exception->reason;

        if (str_starts_with($reason, 'promo:')) {
            $problem = substr($reason, strlen('promo:'));
            $quote = $this->quoteFor($request);

            return new ApiError(
                ErrorCode::PromoCodeRejected,
                QuoteResource::promoMessage($quote->promo, $problem),
                details: ['promo_problem' => $problem, 'quote' => QuoteResource::make($quote)],
            );
        }

        return match ($reason) {
            'extrabed_not_allowed' => new ApiError(ErrorCode::ExtrabedNotAllowed),
            'extrabed_unavailable' => new ApiError(ErrorCode::ExtrabedUnavailable),
            default => new ApiError(
                ErrorCode::RoomUnavailable,
                __('site.checkout.unavailable.'.$reason),
                details: ['availability_status' => $reason],
            ),
        };
    }
}
