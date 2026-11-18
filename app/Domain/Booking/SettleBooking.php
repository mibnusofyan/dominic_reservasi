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
 */
final class SettleBooking
{
    public function __construct(private readonly BookingNotifier $notifier) {}

    /**
     * Tagihan lunas dengan nominal yang sama persis: tagihan dan booking yang masih menunggu menjadi lunas.
     *
     * Tagihan yang sudah kedaluwarsa atau gagal, dan nominal yang berbeda, tidak mengubah apa pun; penanganannya
     * bagian dari rekonsiliasi Doku.
     *
     * Email konfirmasi ke tamu dan hotel dikirim setelah transaksi selesai, hanya bila booking benar-benar menjadi lunas.
     *
     * @return bool true bila booking menjadi lunas
     */
    public function paid(Payment $payment, int $paidAmount, ?string $method = null): bool
    {
        $settled = DB::transaction(function () use ($payment, $paidAmount, $method): bool {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== PaymentStatus::Pending || $paidAmount !== $locked->amount) {
                return false;
            }

            $now = now();
            $locked->forceFill(['status' => PaymentStatus::Paid, 'paid_amount' => $paidAmount, 'method' => $method, 'paid_at' => $now])->save();

            return Booking::query()->whereKey($locked->booking_id)->where('status', BookingStatus::Pending)
                ->update(['status' => BookingStatus::Paid, 'paid_at' => $now]) === 1;
        });

        if ($settled) {
            $this->notifier->paid(Booking::query()->findOrFail($payment->booking_id));
        }

        return $settled;
    }

    /**
     * Tagihan gagal dibuat atau dibatalkan: tagihan dan booking yang masih menunggu menjadi gagal, sehingga kamar dan
     * extrabednya kembali tersedia.
     */
    public function failed(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            Payment::query()->whereKey($payment->id)->where('status', PaymentStatus::Pending)->update(['status' => PaymentStatus::Failed]);
            Booking::query()->whereKey($payment->booking_id)->where('status', BookingStatus::Pending)->update(['status' => BookingStatus::Failed]);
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
                if (Booking::query()->whereKey($booking->id)->where('status', BookingStatus::Pending)->update(['status' => BookingStatus::Expired]) !== 1) {
                    return false;
                }

                Payment::query()->where('booking_id', $booking->id)->where('status', PaymentStatus::Pending)->update(['status' => PaymentStatus::Expired]);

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
