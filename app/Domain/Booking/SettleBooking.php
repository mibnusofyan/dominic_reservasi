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
    /**
     * Tagihan lunas dengan nominal yang sama persis: tagihan dan booking yang masih menunggu menjadi lunas.
     *
     * Tagihan yang sudah kedaluwarsa atau gagal, dan nominal yang berbeda, tidak mengubah apa pun; penanganannya
     * bagian dari rekonsiliasi Doku.
     *
     * @return bool true bila booking menjadi lunas
     */
    public function paid(Payment $payment, int $paidAmount, ?string $method = null): bool
    {
        return DB::transaction(function () use ($payment, $paidAmount, $method): bool {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== PaymentStatus::Pending || $paidAmount !== $locked->amount) {
                return false;
            }

            $now = now();
            $locked->forceFill(['status' => PaymentStatus::Paid, 'paid_amount' => $paidAmount, 'method' => $method, 'paid_at' => $now])->save();

            return Booking::query()->whereKey($locked->booking_id)->where('status', BookingStatus::Pending)
                ->update(['status' => BookingStatus::Paid, 'paid_at' => $now]) === 1;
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
            Booking::query()->whereKey($payment->booking_id)->where('status', BookingStatus::Pending)->update(['status' => BookingStatus::Failed]);
        });
    }

    /**
     * Booking yang lewat batas bayar menjadi kedaluwarsa, beserta tagihannya yang masih menunggu (matriks fitur C-16).
     *
     * @return int jumlah booking yang kedaluwarsa
     */
    public function expireOverdue(): int
    {
        $ids = Booking::query()
            ->where('status', BookingStatus::Pending)
            ->where('expires_at', '<=', now())
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($ids): int {
            $expired = Booking::query()->whereIn('id', $ids)->where('status', BookingStatus::Pending)->update(['status' => BookingStatus::Expired]);
            Payment::query()->whereIn('booking_id', $ids)->where('status', PaymentStatus::Pending)->update(['status' => PaymentStatus::Expired]);

            return $expired;
        });
    }
}
