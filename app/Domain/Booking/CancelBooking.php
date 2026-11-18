<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Staff\Staff;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pembatalan booking oleh staf hotel (matriks fitur E-28), pengganti hapus booking di sistem lama. Booking tetap
 * tersimpan dengan status dibatalkan, waktu, staf, dan alasannya (di jejak status). Stok kamar, extrabed, dan kuota
 * kode promo kembali dengan sendirinya, karena hanya booking yang menunggu atau lunas yang dihitung; booking ini juga
 * tidak lagi dihitung untuk diskon tamu berulang dan tidak diundang menulis ulasan. Dana tidak dikembalikan otomatis.
 */
final class CancelBooking
{
    public const int MAX_REASON = 500;

    public function __construct(
        private readonly BookingHistory $history,
        private readonly BookingNotifier $notifier,
    ) {}

    /**
     * @param  BookingStatus  $seen  status booking yang dilihat staf saat memutuskan membatalkan
     *
     * @throws BookingChanged bila status booking sudah berubah sejak dilihat staf
     */
    public function cancel(Booking $booking, BookingStatus $seen, Staff $staff, string $reason, bool $notifyGuest): void
    {
        if (! $seen->holdsInventory()) {
            throw new InvalidArgumentException('Hanya booking yang menunggu pembayaran atau lunas yang bisa dibatalkan.');
        }

        $cancelled = DB::transaction(function () use ($booking, $seen, $staff, $reason, $notifyGuest): bool {
            // Tagihan dikunci lebih dulu, seperti di SettleBooking, jadi pelunasan dan pembatalan yang bersamaan berjalan
            // satu per satu, dan yang kedua melihat hasil yang pertama.
            Payment::query()->where('booking_id', $booking->id)->lockForUpdate()->get();

            $changed = Booking::query()->whereKey($booking->id)->where('status', $seen)
                ->update(['status' => BookingStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by' => $staff->id]) === 1;

            if (! $changed) {
                return false;
            }

            // Tagihan yang masih menunggu tidak bisa dibayar lagi, supaya pembayaran yang datang belakangan tidak
            // melunasi booking yang sudah dibatalkan.
            Payment::query()->where('booking_id', $booking->id)->where('status', PaymentStatus::Pending)
                ->update(['status' => PaymentStatus::Expired]);

            $this->history->record($booking, BookingEvent::Cancelled, $staff, [
                'reason' => $reason,
                'from' => $seen->value,
                'guest_notified' => $notifyGuest,
            ]);

            return true;
        });

        if (! $cancelled) {
            throw new BookingChanged('Status booking '.$booking->code.' sudah berubah.');
        }

        if ($notifyGuest) {
            $this->notifier->cancelled($booking->refresh());
        }
    }
}
