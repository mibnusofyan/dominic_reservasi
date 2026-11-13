<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Booking\BookingStatus;

/**
 * Membandingkan data lama dengan hasil impor. Impor dianggap lolos bila semua angka cocok.
 */
final class Reconciler
{
    /** Jumlah hari ke depan yang sisa kamarnya dibandingkan malam demi malam. */
    private const int AVAILABILITY_DAYS = 90;

    public function run(ImportContext $context): void
    {
        $this->members($context);
        $this->bookings($context);
        $this->bookingRooms($context);
        $this->availability($context);
    }

    private function members(ImportContext $context): void
    {
        $merged = count($context->report->lists()['member_digabung'] ?? []);
        $legacy = $context->legacy->table('member')->count();
        $maxId = (int) $context->legacy->table('member')->max('id');

        $context->report->check(
            'Member (lama dikurangi yang digabung)',
            $legacy - $merged,
            $context->target->table('members')->where('id', '<=', $maxId)->count(),
        );
    }

    private function bookings(ImportContext $context): void
    {
        $maxId = (int) $context->legacy->table('reservasi')->max('id');
        $notImported = $context->report->lists()['booking_tidak_diimpor'] ?? [];

        $mapped = "CASE
            WHEN payment_type IS NULL OR TRIM(payment_type) = '' THEN 'failed'
            WHEN payment_status IN ('Berhasil', 'Berhasil - Unsettled') THEN 'paid'
            WHEN payment_status = 'Pending' THEN 'pending'
            WHEN payment_status = 'Expired' THEN 'expired'
            ELSE 'failed' END";

        $legacy = $context->legacy->table('reservasi')
            ->whereNotIn('id', $notImported)
            ->selectRaw("hotel_id, {$mapped} AS status, COUNT(*) AS total")
            ->groupByRaw('hotel_id, 2')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [$row->hotel_id.'|'.$row->status => (int) $row->total]);

        $new = $context->target->table('bookings')
            ->where('id', '<=', $maxId)
            ->selectRaw('hotel_id, status, COUNT(*) AS total')
            ->groupBy('hotel_id', 'status')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [$row->hotel_id.'|'.$row->status => (int) $row->total]);

        foreach ($legacy->keys()->merge($new->keys())->unique()->sort() as $key) {
            [$hotel, $status] = explode('|', (string) $key);
            $context->report->check("Booking hotel {$hotel} berstatus {$status}", $legacy->get($key, 0), $new->get($key, 0));
        }

        $context->report->check(
            'Total nominal booking lunas (rupiah)',
            (int) $context->legacy->table('reservasi')
                ->whereNotIn('id', $notImported)
                ->whereNotNull('payment_type')
                ->whereIn('payment_status', ImportContext::LEGACY_PAID_STATUSES)
                ->sum('total_price'),
            (int) $context->target->table('bookings')
                ->where('id', '<=', $maxId)
                ->where('status', BookingStatus::Paid->value)
                ->sum('total'),
        );
    }

    private function bookingRooms(ImportContext $context): void
    {
        $tables = $context->report->tables()['booking_rooms'] ?? ['read' => 0, 'written' => 0, 'skipped' => []];

        $context->report->check(
            'Detail booking (dibaca dikurangi yang dilewati)',
            $tables['read'] - array_sum($tables['skipped']),
            $context->target->table('booking_rooms')
                ->where('id', '<=', (int) $context->legacy->table('reservasi_detail')->max('id'))
                ->count(),
        );
    }

    /**
     * Sisa kamar per malam untuk 90 hari sejak tanggal cutover harus sama dengan "qty" lama.
     * Inilah bukti bahwa konversi sisa menjadi jatah benar.
     */
    private function availability(ImportContext $context): void
    {
        $from = $context->cutover->toDateString();
        $until = $context->cutover->addDays(self::AVAILABILITY_DAYS)->toDateString();
        $roomIds = $context->target->table('rooms')->pluck('id')->flip();

        $legacy = [];

        $rows = $context->legacy->table('rooms_price')
            ->whereBetween('date', [$from, $until])
            ->whereNotNull('id_room')->whereNotNull('price')->whereNotNull('qty')
            ->orderBy('id')
            ->get(['id_room', 'date', 'qty']);

        foreach ($rows as $row) {
            if ($roomIds->has((int) $row->id_room)) {
                // Baris ganda: yang terbaru menang, sama seperti saat impor.
                $legacy[$row->id_room.'|'.substr((string) $row->date, 0, 10)] = max(0, (int) $row->qty);
            }
        }

        $holding = array_map(static fn (BookingStatus $status): string => $status->value, BookingStatus::holdingInventory());

        $sold = $context->target->table('booking_nights AS n')
            ->join('bookings AS b', 'b.id', '=', 'n.booking_id')
            ->whereIn('b.status', $holding)
            ->whereBetween('n.date', [$from, $until])
            ->selectRaw('n.room_id, n.date, SUM(n.quantity) AS sold')
            ->groupBy('n.room_id', 'n.date')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [$row->room_id.'|'.substr((string) $row->date, 0, 10) => (int) $row->sold]);

        $new = [];

        foreach ($context->target->table('room_rates')->whereBetween('date', [$from, $until])->get(['room_id', 'date', 'allotment']) as $rate) {
            $key = $rate->room_id.'|'.substr((string) $rate->date, 0, 10);
            $new[$key] = max(0, (int) $rate->allotment - $sold->get($key, 0));
        }

        $different = 0;

        foreach (array_unique(array_merge(array_keys($legacy), array_keys($new))) as $key) {
            if (($legacy[$key] ?? null) !== ($new[$key] ?? null)) {
                $different++;
                $context->report->listed('malam_dengan_sisa_berbeda', $key);
            }
        }

        $context->report->check('Malam kamar yang dibandingkan ('.self::AVAILABILITY_DAYS.' hari sejak cutover)', count($legacy), count($new));
        $context->report->check('Malam kamar dengan sisa berbeda', 0, $different);
    }
}
