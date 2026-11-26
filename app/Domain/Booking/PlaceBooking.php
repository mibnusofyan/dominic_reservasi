<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Member\Member;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentGateway;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Payment\PaymentUnavailable;
use App\Support\ReadCommitted;

/**
 * Membuat booking yang menunggu pembayaran, beserta tagihannya (matriks fitur C-11, C-12, C-17;
 * RANCANGAN-SKEMA.md §3.5).
 *
 * Ketersediaan dan harga dihitung ulang di dalam satu transaksi setelah baris tarif dikunci, jadi dua booking untuk
 * kamar terakhir tidak bisa sama-sama lolos. Halaman bayar dibuat setelah transaksi selesai, karena memanggil penyedia
 * pembayaran; bila gagal, booking ditandai gagal sehingga stoknya kembali.
 */
final class PlaceBooking
{
    public function __construct(
        private readonly Quoter $quoter,
        private readonly BookingCodes $codes,
        private readonly PaymentGateway $gateway,
        private readonly SettleBooking $settle,
        private readonly BookingNotifier $notifier,
        private readonly BookingHistory $history,
    ) {}

    /**
     * @return Payment tagihan baru, dengan alamat halaman bayar dan relasi booking-nya
     *
     * @throws BookingUnavailable bila kamar atau extrabed tidak lagi tersedia
     * @throws PriceChanged bila tagihan berbeda dari yang ditampilkan ke tamu
     * @throws PaymentUnavailable bila tagihan tidak bisa dibuat
     */
    public function place(Member $member, BookingRequest $request): Payment
    {
        if (! $this->gateway->isConfigured($request->hotel->id)) {
            throw new PaymentUnavailable('Penyedia pembayaran belum diatur.');
        }

        /** @var array{Booking, Payment} $written */
        $written = ReadCommitted::transaction(function () use ($member, $request): array {
            $quote = $this->quoter->lockAndQuote($request->room, $request->stay, $request->extrabeds, $member, $request->promoCode);

            if (($problem = $quote->problem()) !== null) {
                throw new BookingUnavailable($problem);
            }

            // Kode promo yang tadinya diterima bisa habis kuotanya atau berakhir sebelum tamu menekan tombol pesan.
            if ($quote->promo->requested() && ! $quote->promo->isValid()) {
                throw new BookingUnavailable('promo:'.$quote->promo->problem);
            }

            if ($quote->amountDue() !== $request->expectedAmount) {
                throw new PriceChanged($quote->amountDue());
            }

            return $this->write($member, $request, $quote);
        });
        [$booking, $payment] = $written;

        try {
            $checkout = $this->gateway->createCheckout($payment, $booking);
        } catch (PaymentUnavailable $exception) {
            $this->settle->failed($payment);

            throw $exception;
        }

        $payment->forceFill([
            'checkout_url' => $checkout->url,
            'gateway_reference' => $checkout->reference,
            'payment_account_id' => $checkout->accountId,
        ])->save();
        $this->notifier->placed($booking);

        return $payment->setRelation('booking', $booking);
    }

    /**
     * @return array{Booking, Payment}
     */
    private function write(Member $member, BookingRequest $request, Quote $quote): array
    {
        $stay = $request->stay;
        $room = $request->room;
        $expiresAt = now()->addMinutes($quote->terms->dueMinutes);

        $booking = Booking::query()->create([
            'code' => $this->codes->generate($request->hotel->code),
            'hotel_id' => $request->hotel->id,
            'member_id' => $member->id,
            'source' => BookingSource::Web,
            'locale' => app()->getLocale(),
            'status' => BookingStatus::Pending,
            'check_in_date' => $stay->checkIn->toDateString(),
            'check_out_date' => $stay->checkOut()->toDateString(),
            'guest_count' => $stay->guests,
            // Salinan saat booking, supaya invoice tidak berubah bila member mengubah profil.
            'guest_name' => $request->guestName,
            'guest_email' => $member->email,
            'guest_phone' => $request->guestPhone,
            'room_subtotal' => $quote->roomSubtotal(),
            'extrabed_quantity' => $request->extrabeds,
            'extrabed_total' => $quote->extrabedTotal(),
            'discount_total' => $quote->discountTotal(),
            'total' => $quote->total(),
            'payment_fee' => $quote->fee(),
            'pickup_point' => $request->pickupPoint,
            'special_request' => $request->specialRequest,
            'expires_at' => $expiresAt,
        ]);

        $line = $booking->rooms()->create([
            'room_id' => $room->id,
            'room_name' => $room->name,
            'bed_type' => $room->bed_type,
            'quantity' => $stay->rooms,
            'subtotal' => $quote->roomSubtotal(),
        ]);

        foreach ($quote->room->nightlyPrices as $date => $price) {
            $booking->nights()->create([
                'booking_room_id' => $line->id,
                'room_id' => $room->id,
                'date' => $date,
                'quantity' => $stay->rooms,
                'unit_price' => $price,
            ]);
        }

        // Kuota kode promo terpakai dihitung dari baris ini selama booking masih menunggu atau lunas.
        if ($quote->discount !== null) {
            $booking->discounts()->create([
                'type' => $quote->discount->type,
                'promo_code_id' => $quote->discount->promo?->id,
                'label' => $quote->discount->label,
                'amount' => $quote->discount->amount,
            ]);
        }

        $payment = $booking->payments()->create([
            'gateway' => $this->gateway->code(),
            'invoice_number' => $booking->code,
            'amount' => $quote->amountDue(),
            'status' => PaymentStatus::Pending,
            'expires_at' => $expiresAt,
        ]);

        $this->history->record($booking, BookingEvent::Created, $member, [
            'invoice_number' => $payment->invoice_number,
            'amount' => $payment->amount,
        ]);

        return [$booking, $payment];
    }
}
