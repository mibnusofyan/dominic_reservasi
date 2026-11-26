<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use Illuminate\Support\Facades\DB;

/**
 * Perubahan status booking karena pembayaran. Setiap perubahan bersyarat pada status lama, jadi aman bila dua proses
 * (misalnya notifikasi Doku dan penjadwal kedaluwarsa) berjalan bersamaan. Stok tidak pernah disentuh: booking yang
 * tidak lagi menunggu atau lunas otomatis berhenti dihitung sebagai terjual.
 *
 * Urutan kunci di semua perubahan status sama: tagihan dulu, baru booking (lihat juga CancelBooking), jadi dua perubahan
 * yang bersamaan pada booking yang sama berjalan satu per satu, tanpa saling menunggu. Setiap perubahan dicatat di
 * jejak status booking dengan pelaku sistem.
 */
final class SettleBooking
{
    public function __construct(
        private readonly BookingNotifier $notifier,
        private readonly BookingHistory $history,
    ) {}

    /**
     * Tagihan lunas dengan nominal yang sama persis: tagihan dan booking yang masih menunggu menjadi lunas.
     *
     * Tagihan yang sudah kedaluwarsa atau gagal, dan nominal yang berbeda, tidak mengubah apa pun; pembayaran seperti
     * itu dicatat lewat unsettled().
     *
     * Email konfirmasi ke tamu dan hotel dikirim setelah transaksi selesai, hanya bila booking benar-benar menjadi lunas.
     *
     * @return bool true bila booking menjadi lunas
     */
    public function paid(Payment $payment, int $paidAmount, ?string $method = null): bool
    {
        $booking = DB::transaction(function () use ($payment, $paidAmount, $method): ?Booking {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== PaymentStatus::Pending || $paidAmount !== $locked->amount) {
                return null;
            }

            $now = now();
            $locked->forceFill(['status' => PaymentStatus::Paid, 'paid_amount' => $paidAmount, 'method' => $method, 'paid_at' => $now])->save();

            $changed = Booking::query()->whereKey($locked->booking_id)->where('status', BookingStatus::Pending)
                ->update(['status' => BookingStatus::Paid, 'paid_at' => $now]) === 1;

            if (! $changed) {
                return null;
            }

            $booking = Booking::query()->findOrFail($locked->booking_id);
            $this->history->record($booking, BookingEvent::Paid, properties: [
                'invoice_number' => $locked->invoice_number,
                'amount' => $paidAmount,
                'method' => $method,
            ]);

            return $booking;
        });

        if ($booking === null) {
            return false;
        }

        $this->notifier->paid($booking);

        return true;
    }

    /**
     * Pembayaran yang diterima penyedia tetapi tidak melunasi booking, karena tagihannya sudah ditutup (kedaluwarsa,
     * gagal, atau bookingnya dibatalkan) atau nominalnya berbeda. Status tidak diubah, karena kamarnya mungkin sudah
     * dipesan tamu lain. Nominal, kanal, dan waktunya dicatat sekali di tagihan, beserta catatan di jejak status booking,
     * supaya staf bisa memeriksanya dan mengembalikan dana bila perlu.
     *
     * @return bool true bila pembayaran itu baru dicatat
     */
    public function unsettled(Payment $payment, int $paidAmount, ?string $method = null): bool
    {
        return DB::transaction(function () use ($payment, $paidAmount, $method): bool {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status === PaymentStatus::Paid || $locked->paid_amount !== null) {
                return false;
            }

            $locked->forceFill(['paid_amount' => $paidAmount, 'method' => $method, 'paid_at' => now()])->save();

            $this->history->record(Booking::query()->findOrFail($locked->booking_id), BookingEvent::PaymentUnsettled, properties: [
                'invoice_number' => $locked->invoice_number,
                'amount' => $paidAmount,
                'method' => $method,
            ]);

            return true;
        });
    }

    /**
     * Tagihan gagal dibuat atau dibatalkan: tagihan dan booking yang masih menunggu menjadi gagal, sehingga kamar dan
     * extrabednya kembali tersedia.
     */
    public function failed(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            Payment::query()->whereKey($payment->id)->where('status', PaymentStatus::Pending)->update(['status' => PaymentStatus::Failed]);

            $changed = Booking::query()->whereKey($payment->booking_id)->where('status', BookingStatus::Pending)
                ->update(['status' => BookingStatus::Failed]) === 1;

            if ($changed) {
                $this->history->record(Booking::query()->findOrFail($payment->booking_id), BookingEvent::Failed, properties: [
                    'invoice_number' => $payment->invoice_number,
                ]);
            }
        });
    }

    /**
     * Booking yang lewat batas bayar menjadi kedaluwarsa, beserta tagihannya yang masih menunggu (matriks fitur C-16).
     * Setiap booking diubah dengan syarat statusnya masih menunggu, jadi booking yang baru saja lunas tidak ikut
     * kedaluwarsa, dan hanya booking yang benar-benar berubah yang dikirimi email.
     *
     * @return int jumlah booking yang kedaluwarsa
     */
    public function expireOverdue(): int
    {
        $bookings = Booking::query()
            ->where('status', BookingStatus::Pending)
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->get();

        $expired = 0;

        foreach ($bookings as $booking) {
            $changed = DB::transaction(function () use ($booking): bool {
                Payment::query()->where('booking_id', $booking->id)->lockForUpdate()->get();

                if (Booking::query()->whereKey($booking->id)->where('status', BookingStatus::Pending)->update(['status' => BookingStatus::Expired]) !== 1) {
                    return false;
                }

                Payment::query()->where('booking_id', $booking->id)->where('status', PaymentStatus::Pending)->update(['status' => PaymentStatus::Expired]);
                $this->history->record($booking, BookingEvent::Expired);

                return true;
            });

            if ($changed) {
                $expired++;
                $this->notifier->expired($booking->refresh());
            }
        }

        return $expired;
    }
}
