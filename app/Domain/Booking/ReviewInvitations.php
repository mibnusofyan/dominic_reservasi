<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Undangan ulasan lewat email (matriks fitur D-07): satu kali per booking lunas, sehari setelah tanggal check-out
 * (MATRIKS-FITUR.md A.7). Hanya check-out dalam beberapa hari terakhir yang diundang (config/booking.php), jadi booking
 * lama hasil impor tidak ikut diundang sekaligus.
 */
final class ReviewInvitations
{
    public function __construct(private readonly BookingNotifier $notifier) {}

    /**
     * @return int jumlah undangan yang dikirim
     */
    public function send(): int
    {
        $latest = today()->subDays((int) config('booking.review_invite_after_days'));
        $earliest = today()->subDays((int) config('booking.review_invite_window_days'));

        $bookings = Booking::query()
            ->where('status', BookingStatus::Paid)
            ->whereBetween('check_out_date', [$earliest->toDateString(), $latest->toDateString()])
            ->whereNull('review_invited_at')
            ->whereDoesntHave('review')
            // Akun yang sudah dihapus tidak dikirimi email.
            ->whereHas('member', fn ($query) => $query->whereNull('deleted_at'))
            ->with('member')
            ->orderBy('id')
            ->get();

        $sent = 0;

        foreach ($bookings as $booking) {
            // Alamat yang tidak sah dari data lama akan ditolak pengirim email; dilewati supaya tidak menumpuk sebagai
            // antrean gagal setiap hari.
            if (filter_var($booking->member->email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            // Ditandai dulu dengan syarat belum diundang, jadi penjadwal yang berjalan dua kali tidak mengirim dua kali.
            $claimed = Booking::query()->whereKey($booking->id)->whereNull('review_invited_at')
                ->update(['review_invited_at' => now()]) === 1;

            if ($claimed) {
                $this->notifier->reviewInvitation($booking);
                $sent++;
            }
        }

        return $sent;
    }
}
