<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Jejak perubahan status booking (matriks fitur E-26) di tabel activity_log: kapan, oleh siapa (member, staf, atau
 * sistem), dan keterangannya. Pelaku selalu diisi eksplisit. Tanpa itu paket activitylog memakai pengguna yang sedang
 * masuk, padahal pelunasan dikonfirmasi penyedia pembayaran, bukan oleh tamu yang membuka halaman bayar.
 *
 * Catatan ditulis di dalam transaksi perubahan statusnya, jadi tidak ada perubahan tanpa catatan. Hotel booking ikut
 * disimpan (properti hotel_id), supaya log aktivitas bisa disaring per hotel seperti log lainnya.
 */
final class BookingHistory
{
    public const string LOG = 'booking';

    /**
     * @param  Model|null  $causer  member atau staf; kosong untuk perubahan oleh sistem
     * @param  array<string, mixed>  $properties
     */
    public function record(Booking $booking, BookingEvent $event, ?Model $causer = null, array $properties = []): void
    {
        $logger = activity(self::LOG)->performedOn($booking)->event($event->value)
            ->withProperties($properties + ['hotel_id' => $booking->hotel_id]);

        if ($causer === null) {
            $logger->causedByAnonymous();
        } else {
            $logger->causedBy($causer);
        }

        $logger->log($event->description());
    }

    /**
     * Riwayat status sebuah booking, terlama lebih dulu.
     *
     * @return Collection<int, Activity>
     */
    public function of(Booking $booking): Collection
    {
        return Activity::query()->inLog(self::LOG)->forSubject($booking)->with('causer')->oldest('id')->get();
    }
}
