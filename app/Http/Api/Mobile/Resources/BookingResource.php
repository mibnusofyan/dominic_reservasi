<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Resources;

use App\Domain\Booking\AppLinks;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingRoom;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\BedType;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Promotion\BookingDiscount;
use App\Domain\Promotion\BookingDiscountType;
use App\Http\Api\Mobile\Support\ImageSet;
use App\Http\Api\Mobile\Support\InvoicePdf;
use Carbon\CarbonInterface;

/**
 * Objek Booking, BookingDetail, dan PaymentStatus (docs/mobile/KONTRAK-API.md §5.1). Semua booking member ikut, dari situs,
 * aplikasi, maupun impor sistem lama; asalnya di source.
 */
final class BookingResource
{
    /**
     * Relasi yang dibaca summary(); detail() juga membaca DETAIL_WITH.
     *
     * @var list<string>
     */
    public const array WITH = ['hotel', 'rooms.room.media', 'payments'];

    /**
     * Relasi tambahan yang dibaca detail(): harga per malam, potongan, dan ulasan member.
     *
     * @var list<string>
     */
    public const array DETAIL_WITH = ['nights', 'discounts', 'review.member'];

    /**
     * @return array<string, mixed>
     */
    public static function summary(Booking $booking): array
    {
        $line = self::line($booking);

        return [
            'code' => $booking->code,
            'source' => $booking->source->value,
            'status' => self::status($booking),
            'hotel' => HotelResource::ref($booking->hotel),
            'room' => $line === null ? null : [
                'id' => $line->room_id,
                'name' => $line->room_name,
                'bed_type' => ($bedType = $line->getAttribute('bed_type')) instanceof BedType ? $bedType->value : null,
            ],
            'image' => $line?->room === null ? null : ImageSet::first($line->room->imageSet('images')),
            'check_in' => $booking->check_in_date->toDateString(),
            'check_out' => $booking->check_out_date->toDateString(),
            'nights' => (int) $booking->check_in_date->diffInDays($booking->check_out_date),
            'rooms' => (int) $booking->rooms->sum('quantity'),
            'guests' => $booking->guest_count,
            'amount_due' => $booking->total + $booking->payment_fee,
            'expires_at' => self::time($booking->expires_at),
            'created_at' => self::time($booking->created_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Booking $booking): array
    {
        $line = self::line($booking);
        /** @var BookingDiscount|null $discount */
        $discount = $booking->discounts->sortBy('id')->first();

        return self::summary($booking) + [
            'guest_name' => $booking->guest_name,
            'guest_email' => $booking->guest_email,
            'guest_phone' => $booking->guest_phone,
            'extrabeds' => $booking->extrabed_quantity,
            'pickup_point' => $booking->pickup_point?->value,
            'special_request' => $booking->special_request,
            'nightly_prices' => $line === null ? [] : self::nights($booking, $line),
            'room_subtotal' => $booking->room_subtotal,
            'extrabed_total' => $booking->extrabed_total,
            'discount' => $discount === null ? null : [
                'type' => ($type = $discount->getAttribute('type')) instanceof BookingDiscountType ? $type->value : null,
                'label' => $discount->label,
                'amount' => $discount->amount,
            ],
            'discount_total' => $booking->discount_total,
            'total' => $booking->total,
            'fee' => $booking->payment_fee,
            'payment_url' => self::payable($booking)?->checkout_url,
            'invoice_url' => InvoicePdf::isAvailable($booking) ? AppLinks::invoiceUrl($booking) : null,
            'paid_at' => self::time($booking->paid_at),
            'cancelled_at' => self::time($booking->cancelled_at),
            // Pembayaran yang diterima setelah tagihan ditutup, atau dengan nominal lain (SettleBooking::unsettled): status
            // tidak berubah, jadi aplikasi meminta tamu menghubungi hotel.
            'payment_received_after_close' => $booking->payments->contains(
                fn (Payment $payment): bool => $payment->paid_amount !== null && $payment->status !== PaymentStatus::Paid,
            ),
            // Seperti tautan "Tulis ulasan" di halaman booking situs: setelah menginap, selama belum ada ulasan (M-12).
            'reviewable' => $booking->isReviewable() && $booking->review === null,
            'review' => $booking->review === null ? null : ContentResource::myReview($booking->review->setRelation('booking', $booking)),
        ];
    }

    /**
     * Jawaban GET /me/bookings/{code}/payment-status.
     *
     * @return array<string, mixed>
     */
    public static function paymentStatus(Booking $booking): array
    {
        return [
            'code' => $booking->code,
            'status' => self::status($booking),
            'payment_url' => self::payable($booking)?->checkout_url,
            'expires_at' => self::time($booking->expires_at),
            'paid_at' => self::time($booking->paid_at),
        ];
    }

    /**
     * Status untuk aplikasi (rencana §4.1.6): booking yang menunggu tetapi lewat batas bayar sudah kedaluwarsa walaupun
     * jadwal bookings:expire belum berjalan, dan booking lunas yang tanggal check-out-nya sudah lewat selesai.
     */
    public static function status(Booking $booking): string
    {
        return match ($booking->status) {
            BookingStatus::Pending => $booking->expires_at?->isFuture() === true ? 'awaiting_payment' : 'expired',
            BookingStatus::Paid => $booking->check_out_date->lt(today()) ? 'completed' : 'paid',
            default => $booking->status->value,
        };
    }

    /**
     * Tagihan yang masih bisa dibayar: booking menunggu dan belum lewat batas bayar, tagihan menunggu dengan halaman bayar.
     */
    public static function payable(Booking $booking): ?Payment
    {
        if (self::status($booking) !== 'awaiting_payment') {
            return null;
        }

        /** @var Payment|null $payment */
        $payment = $booking->payments
            ->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Pending && $payment->checkout_url !== null)
            ->sortByDesc('id')
            ->first();

        return $payment;
    }

    /**
     * Baris kamar pertama. Booking situs dan aplikasi selalu satu baris; impor sistem lama bisa lebih.
     */
    private static function line(Booking $booking): ?BookingRoom
    {
        /** @var BookingRoom|null $line */
        $line = $booking->rooms->sortBy('id')->first();

        return $line;
    }

    /**
     * Harga satu kamar per malam dari baris malam booking, urut tanggal.
     *
     * @return list<array{date: string, price: int|null}>
     */
    private static function nights(Booking $booking, BookingRoom $line): array
    {
        $prices = [];

        foreach ($booking->nights as $night) {
            $date = $night->getAttribute('date');

            if ($night->booking_room_id === $line->id && $date instanceof CarbonInterface) {
                $prices[$date->toDateString()] = $night->unit_price;
            }
        }

        ksort($prices);

        return array_map(
            static fn (string $date, ?int $price): array => ['date' => $date, 'price' => $price],
            array_keys($prices),
            array_values($prices),
        );
    }

    private static function time(?CarbonInterface $time): ?string
    {
        return $time?->toIso8601String();
    }
}
