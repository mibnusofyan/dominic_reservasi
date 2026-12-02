<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Member\Member;
use App\Domain\Payment\Doku\DokuPayments;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Payment\PaymentUnavailable;
use App\Http\Api\Mobile\Requests\PageRequest;
use App\Http\Api\Mobile\Resources\BookingResource;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\ErrorCode;
use App\Http\Api\Mobile\Support\InvoicePdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Riwayat, detail, status bayar, dan invoice booking milik member (docs/mobile/KONTRAK-API.md §5.5–§5.6). Semua booking
 * member ikut, dari situs, aplikasi, dan impor. Booking member lain dijawab 404, seperti halaman booking situs.
 */
final class MyBookingController
{
    /** Cek status Doku tidak dikirim segera setelah tagihan dibuat, sesuai anjuran Doku (sama dengan DokuPayments). */
    public const int CHECK_AFTER_SECONDS = 60;

    /** Paling sering satu cek status Doku per tagihan dalam selang ini, berapa pun permintaan aplikasi. */
    public const int CHECK_EVERY_SECONDS = 15;

    public function index(PageRequest $request): JsonResponse
    {
        $page = self::member($request)->bookings()
            ->with(BookingResource::WITH)
            ->latest('id')
            ->paginate($request->perPage(), page: $request->page());

        return ApiResponse::ok(
            array_map(BookingResource::summary(...), $page->items()),
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        );
    }

    public function show(Request $request, string $code): JsonResponse
    {
        return ApiResponse::ok(BookingResource::detail(self::booking($request, $code, BookingResource::DETAIL_WITH)));
    }

    /**
     * Status bayar untuk polling setelah halaman bayar dibuka (rencana §4.1.4). Selama booking menunggu, tagihan Doku yang
     * berumur paling sedikit 60 detik ditanyakan ke Doku, paling sering sekali per 15 detik per tagihan; pelunasannya
     * lewat jalur yang sama dengan notifikasi Doku (DokuPayments::check → SettleBooking).
     */
    public function paymentStatus(Request $request, DokuPayments $doku, string $code): JsonResponse
    {
        $booking = self::booking($request, $code);
        $payment = self::checkable($booking);

        if ($payment !== null && Cache::add('mobile:payment-check:'.$payment->id, true, self::CHECK_EVERY_SECONDS)) {
            try {
                $doku->check($payment);
            } catch (PaymentUnavailable) {
                // Doku tidak bisa dihubungi: status tetap; notifikasi dan payments:reconcile tetap berjalan.
            }

            $booking->refresh()->load(BookingResource::WITH);
        }

        return ApiResponse::ok(BookingResource::paymentStatus($booking));
    }

    /**
     * Invoice PDF booking lunas, dokumen yang sama dengan invoice situs (InvoiceController). Booking lain dijawab 404.
     * Browser HP memakai invoice_url bertanda tangan dari detail booking, karena tidak membawa token.
     */
    public function invoice(Request $request, string $code): Response
    {
        $booking = self::booking($request, $code, InvoicePdf::WITH);

        if (! InvoicePdf::isAvailable($booking)) {
            throw new ApiError(ErrorCode::NotFound);
        }

        return InvoicePdf::download($booking);
    }

    private static function member(Request $request): Member
    {
        $member = $request->user('mobile');

        return $member instanceof Member ? $member : throw new ApiError(ErrorCode::Unauthenticated);
    }

    /**
     * @param  list<string>  $with  relasi tambahan
     */
    private static function booking(Request $request, string $code, array $with = []): Booking
    {
        return self::member($request)->bookings()
            ->where('code', $code)
            ->with([...BookingResource::WITH, ...$with])
            ->first() ?? throw new ApiError(ErrorCode::NotFound);
    }

    /**
     * Tagihan Doku terbaru yang masih menunggu dan cukup umur untuk ditanyakan, selama bookingnya menunggu.
     */
    private static function checkable(Booking $booking): ?Payment
    {
        if ($booking->status !== BookingStatus::Pending) {
            return null;
        }

        /** @var Payment|null $payment */
        $payment = $booking->payments
            ->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Pending && $payment->gateway === GatewayCode::Doku)
            ->sortByDesc('id')
            ->first();

        return $payment !== null && $payment->created_at?->lte(now()->subSeconds(self::CHECK_AFTER_SECONDS)) === true ? $payment : null;
    }
}
