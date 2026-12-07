<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Catalog\BedType;

/**
 * Jenis kamar, kamar, lalu harga dan jatah per malam untuk kamar dan extrabed.
 *
 * Di sistem lama kolom "qty" adalah SISA kamar. Di skema baru yang disimpan adalah JATAH,
 * jadi jatah = sisa lama + kamar yang sudah terjual untuk malam itu. Setelah impor,
 * sisa yang dihitung sistem baru sama dengan "qty" lama.
 */
final class ImportCatalogAndRates extends Importer
{
    public function run(ImportContext $context): void
    {
        $hotelIds = $context->target->table('hotels')->pluck('id')->flip()->all();

        $this->roomTypes($context, $hotelIds);
        $this->rooms($context, $hotelIds);
        $this->roomRates($context);
        $this->extrabedRates($context, $hotelIds);
    }

    /**
     * Mengubah nilai lama seperti ["Double"] menjadi jenis tempat tidur. Null bila tidak dikenal.
     */
    public static function bedType(mixed $value): ?BedType
    {
        $decoded = json_decode((string) $value, true);
        $name = strtolower(trim((string) (is_array($decoded) ? ($decoded[0] ?? '') : $value)));

        return BedType::tryFrom($name);
    }

    /**
     * @param  array<int, int>  $hotelIds
     */
    private function roomTypes(ImportContext $context, array $hotelIds): void
    {
        $now = now();
        $rows = [];

        foreach ($context->legacy->table('room_type')->orderBy('id')->get() as $row) {
            $context->report->read('room_types', 1);

            if (! isset($hotelIds[(int) $row->hotel_id])) {
                $context->report->skip('room_types', 'hotel tidak ada');

                continue;
            }

            $rows[] = [
                'id' => (int) $row->id,
                'hotel_id' => (int) $row->hotel_id,
                'name' => $this->fit($context, 'room_types', 'name', $row->name, 50) ?? 'Tanpa nama',
                'sort_order' => $this->int($row->no_urut),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert($context, 'room_types', $rows);
    }

    /**
     * @param  array<int, int>  $hotelIds
     */
    private function rooms(ImportContext $context, array $hotelIds): void
    {
        $now = now();
        $typeIds = $context->target->table('room_types')->pluck('id')->flip();
        $rows = [];
        $position = [];

        // Urutan lama berupa satu karakter ("A" sampai "]"); diubah menjadi nomor urut per hotel.
        foreach ($context->legacy->table('rooms')->orderBy('hotel_id')->orderBy('sorting')->orderBy('id_room')->get() as $row) {
            $context->report->read('rooms', 1);
            $hotelId = (int) $row->hotel_id;

            if (! isset($hotelIds[$hotelId]) || ! $typeIds->has((int) $row->id_room_type)) {
                $context->report->skip('rooms', 'hotel atau jenis kamar tidak ada');

                continue;
            }

            $bedType = self::bedType($row->bed_type);

            if ($bedType === null) {
                $context->report->skip('rooms', 'jenis tempat tidur tidak dikenal; diisi double');
            }

            $units = $this->int($row->rooms_qty);
            $position[$hotelId] = ($position[$hotelId] ?? 0) + 1;

            $rows[] = [
                'id' => (int) $row->id_room,
                'hotel_id' => $hotelId,
                'room_type_id' => (int) $row->id_room_type,
                'name' => $this->fit($context, 'rooms', 'name', $row->room_name, 80) ?? 'Tanpa nama',
                'description' => $this->plainText($row->room_description),
                'capacity' => $this->int($row->bed_capacity),
                'bed_type' => ($bedType ?? BedType::Double)->value,
                'includes_breakfast' => trim((string) $row->meal) === 'Breakfast',
                'has_wifi' => (bool) $row->wifi,
                'is_smoking' => trim((string) $row->is_smoking) === 'Smoking',
                'allows_extrabed' => (bool) $row->add_bed,
                'base_price' => $this->int($row->price_idr),
                'total_units' => $units,
                'sort_order' => $position[$hotelId],
                // Sistem lama menyembunyikan kamar dengan jumlah unit 0.
                'is_active' => $units > 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert($context, 'rooms', $rows);
    }

    private function roomRates(ImportContext $context): void
    {
        $now = now();
        $from = $context->ratesFrom()->toDateString();
        $until = $context->ratesUntil()->toDateString();
        $roomIds = $context->target->table('rooms')->pluck('id')->flip();
        $sold = $this->soldRoomNights($context, $from, $until);

        /** @var array<string, array{room_id: int, date: string, price: int, qty: int}> $rates */
        $rates = [];

        $context->legacy->table('rooms_price')->orderBy('id')->chunk(5000, function ($chunk) use ($context, $from, $until, $roomIds, &$rates): void {
            foreach ($chunk as $row) {
                $context->report->read('room_rates', 1);

                if ($row->id_room === null || $row->date === null || $row->price === null || $row->qty === null) {
                    $context->report->skip('room_rates', 'baris tidak lengkap');

                    continue;
                }

                $date = substr((string) $row->date, 0, 10);

                if ($date < $from || $date > $until) {
                    $context->report->skip('room_rates', 'di luar jendela impor');

                    continue;
                }

                if (! $roomIds->has((int) $row->id_room)) {
                    $context->report->skip('room_rates', 'kamar tidak ada');

                    continue;
                }

                $key = $row->id_room.'|'.$date;
                $rate = ['room_id' => (int) $row->id_room, 'date' => $date, 'price' => $this->int($row->price), 'qty' => (int) $row->qty];

                // Pasangan kamar dan tanggal yang ganda: baris yang lebih baru dipakai.
                if (isset($rates[$key])) {
                    $same = $rates[$key]['price'] === $rate['price'] && $rates[$key]['qty'] === $rate['qty'];
                    $context->report->skip('room_rates', $same ? 'baris ganda dengan nilai sama' : 'baris ganda dengan nilai berbeda; yang terbaru dipakai');
                }

                $rates[$key] = $rate;
            }
        });

        $rows = [];

        foreach ($rates as $key => $rate) {
            if ($rate['qty'] < 0) {
                $context->report->skip('room_rates', 'sisa negatif (malam terjual berlebih); sisa dianggap 0');
                $context->report->listed('malam_terjual_berlebih', $key);
            }

            $rows[] = [
                'room_id' => $rate['room_id'],
                'date' => $rate['date'],
                'price' => $rate['price'],
                'allotment' => max(0, $rate['qty']) + ($sold[$key] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert($context, 'room_rates', $rows, ['room_id', 'date']);
    }

    /**
     * Kamar terjual per kamar per malam di data lama, dari booking yang masih memegang kamar.
     *
     * @return array<string, int> "id_kamar|tanggal" → jumlah kamar
     */
    private function soldRoomNights(ImportContext $context, string $from, string $until): array
    {
        $sold = [];

        $details = $context->legacy->table('reservasi_detail AS d')
            ->join('reservasi AS r', 'r.id', '=', 'd.id_reservasi')
            ->whereNotNull('r.payment_type')
            ->whereIn('r.payment_status', ImportContext::LEGACY_HOLDING_STATUSES)
            ->where('d.date_checkout', '>', $from)
            ->where('d.date_checkin', '<=', $until)
            ->whereRaw('DATEDIFF(d.date_checkout, d.date_checkin) BETWEEN 1 AND ?', [ImportContext::MAX_NIGHTS])
            ->get(['d.id_room', 'd.date_checkin', 'd.date_checkout', 'd.qty_room']);

        foreach ($details as $detail) {
            $night = date_create_immutable((string) $detail->date_checkin);
            $checkout = date_create_immutable((string) $detail->date_checkout);

            while ($night !== false && $night < $checkout) {
                $key = $detail->id_room.'|'.$night->format('Y-m-d');
                $sold[$key] = ($sold[$key] ?? 0) + (int) $detail->qty_room;
                $night = $night->modify('+1 day');
            }
        }

        return $sold;
    }

    /**
     * Tarif extrabed lama dicatat per hotel per tanggal. Jatahnya diimpor apa adanya:
     * sistem lama hanya mengurangi stok tanggal check-in, jadi sisa lama tidak bisa
     * dikonversi ke jatah per malam dengan tepat.
     *
     * @param  array<int, int>  $hotelIds
     */
    private function extrabedRates(ImportContext $context, array $hotelIds): void
    {
        $now = now();
        $from = $context->ratesFrom()->toDateString();
        $until = $context->ratesUntil()->toDateString();
        $rows = [];

        foreach ($context->legacy->table('extrabed_price')->orderBy('id')->get() as $row) {
            $context->report->read('extrabed_rates', 1);
            $date = substr((string) $row->date, 0, 10);

            if (! isset($hotelIds[(int) $row->hotel_id])) {
                $context->report->skip('extrabed_rates', 'hotel tidak ada');
            } elseif ($date < $from || $date > $until) {
                $context->report->skip('extrabed_rates', 'di luar jendela impor');
            } else {
                if (isset($rows[$row->hotel_id.'|'.$date])) {
                    $context->report->skip('extrabed_rates', 'baris ganda; yang terbaru dipakai');
                }

                $rows[$row->hotel_id.'|'.$date] = [
                    'hotel_id' => (int) $row->hotel_id,
                    'date' => $date,
                    'price' => $this->int($row->price),
                    'allotment' => $this->int($row->qty),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $this->upsert($context, 'extrabed_rates', array_values($rows), ['hotel_id', 'date']);
    }
}
