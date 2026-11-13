<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\PickupPoint;
use App\Domain\Catalog\BedType;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Promotion\BookingDiscountType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Booking beserta kamar, malam, tagihan, dan potongan lamanya.
 *
 * ID booking dan ID detail dipertahankan. ID tagihan disamakan dengan ID booking,
 * karena di sistem lama satu booking punya tepat satu tagihan.
 */
final class ImportBookings extends Importer
{
    public function run(ImportContext $context): void
    {
        $members = $context->target->table('members')->get(['id', 'first_name', 'last_name', 'email', 'phone'])->keyBy('id');
        $hotelIds = $context->target->table('hotels')->pluck('id')->flip();
        $details = $this->details($context);
        $this->restoreDeletedRooms($context, $details);
        // Dibaca setelah kamar terhapus dibuat ulang, supaya kamar itu ikut terbaca.
        $rooms = $context->target->table('rooms')->get(['id', 'name', 'bed_type'])->keyBy('id');

        $seenCodes = [];
        $usedDetails = 0;

        $context->legacy->table('reservasi')->orderBy('id')->chunk(1000, function ($chunk) use ($context, $members, $hotelIds, $details, $rooms, &$seenCodes, &$usedDetails): void {
            $bookings = $bookingRooms = $nights = $payments = $discounts = [];

            foreach ($chunk as $row) {
                $context->report->read('bookings', 1);
                $id = (int) $row->id;
                $memberId = $context->memberMap[(int) $row->id_member] ?? null;

                if (! $hotelIds->has((int) $row->hotel_id) || $memberId === null || ! $members->has($memberId)) {
                    $context->report->skip('bookings', 'hotel atau member tidak ada');
                    $context->report->listed('booking_tidak_diimpor', $id);

                    continue;
                }

                $hasPayment = $this->text($row->payment_type) !== null;
                $status = $hasPayment ? $this->status((string) $row->payment_status) : BookingStatus::Failed;
                $code = $this->uniqueCode($context, (string) $row->kode_unik, $id, $seenCodes);
                $member = $members->get($memberId);
                $created = $this->timestamp($row->created_at) ?? now()->toDateTimeString();

                // Baris tertinggal tidak punya tanggal menginap; tanggal pemesanan dipakai sebagai gantinya.
                $checkIn = $this->date($row->date_checkin) ?? substr($created, 0, 10);
                $checkOut = $this->date($row->date_checkout) ?? CarbonImmutable::parse($checkIn)->addDay()->toDateString();

                if ($row->date_checkin === null) {
                    $context->report->skip('bookings', 'tanpa tanggal menginap; diisi dari tanggal pemesanan');
                }

                $total = $this->int($row->total_price);
                $discount = $this->int($row->discount);
                $extrabedTotal = $this->int($row->price_extrabed);
                $fee = $this->int($row->fee_booking);

                $bookings[] = [
                    'id' => $id,
                    'code' => $code,
                    'hotel_id' => (int) $row->hotel_id,
                    'member_id' => $memberId,
                    'source' => (trim((string) $row->payment_type) === 'Doku Payment (Mobile)' ? BookingSource::Mobile : BookingSource::Web)->value,
                    'status' => $status->value,
                    'check_in_date' => $checkIn,
                    'check_out_date' => $checkOut,
                    'guest_count' => $this->int($row->qty_guest),
                    'guest_name' => mb_substr(trim(($member->first_name ?? '').' '.($member->last_name ?? '')), 0, 150) ?: 'Tamu',
                    'guest_email' => $member->email,
                    'guest_phone' => $member->phone,
                    'room_subtotal' => max(0, $total + $discount - $extrabedTotal),
                    'extrabed_quantity' => $this->int($row->extrabed),
                    'extrabed_total' => $extrabedTotal,
                    'discount_total' => $discount,
                    'total' => $total,
                    'payment_fee' => $fee,
                    'pickup_point' => match (strtolower(trim((string) $row->pik_up))) {
                        'stasiun' => PickupPoint::Station->value,
                        'terminal' => PickupPoint::Terminal->value,
                        default => null,
                    },
                    'special_request' => $this->text($row->keterangan),
                    'expires_at' => $this->timestamp($row->date_expayed),
                    'created_at' => $created,
                    'updated_at' => $this->timestamp($row->updated_at) ?? $created,
                ];

                if ($discount > 0) {
                    $discounts[] = [
                        'booking_id' => $id,
                        'type' => BookingDiscountType::LegacyVoucher->value,
                        'promo_code_id' => null,
                        'label' => 'Voucher (sistem lama)',
                        'amount' => $discount,
                        'created_at' => $created,
                        'updated_at' => $created,
                    ];
                }

                if ($hasPayment) {
                    $payments[] = $this->payment($context, $row, $id, $code, $status, $total + $fee, $created);
                }

                $detail = $details->get($id);

                if ($detail === null) {
                    $context->report->skip('bookings', $hasPayment ? 'tanpa detail kamar; status diimpor apa adanya' : 'baris tertinggal tanpa tagihan dan tanpa detail; diimpor sebagai gagal');

                    continue;
                }

                $room = $rooms->get((int) $detail->id_room);

                if ($room === null) {
                    $context->report->skip('booking_rooms', 'kamar tidak ada dan tidak bisa dibuat ulang');

                    continue;
                }

                $usedDetails++;
                $bedType = ImportCatalogAndRates::bedType($detail->bed_type) ?? BedType::from((string) $room->bed_type);

                $bookingRooms[] = [
                    'id' => (int) $detail->id,
                    'booking_id' => $id,
                    'room_id' => (int) $detail->id_room,
                    'room_name' => (string) $room->name,
                    'bed_type' => $bedType->value,
                    'quantity' => (int) $detail->qty_room,
                    // Di data lama "harga" adalah harga satu kamar untuk seluruh masa menginap.
                    'subtotal' => $this->int($detail->harga) * (int) $detail->qty_room,
                    'created_at' => $created,
                    'updated_at' => $created,
                ];

                $nightCount = (int) CarbonImmutable::parse((string) $detail->date_checkin)->diffInDays(CarbonImmutable::parse((string) $detail->date_checkout), false);

                if ($nightCount < 1 || $nightCount > ImportContext::MAX_NIGHTS) {
                    $context->report->skip('booking_nights', 'jumlah malam di luar 1–'.ImportContext::MAX_NIGHTS.'; malam tidak dibuat');
                    $context->report->listed('booking_tanpa_malam', $id);

                    continue;
                }

                for ($offset = 0; $offset < $nightCount; $offset++) {
                    $nights[] = [
                        'booking_id' => $id,
                        'booking_room_id' => (int) $detail->id,
                        'room_id' => (int) $detail->id_room,
                        'date' => CarbonImmutable::parse((string) $detail->date_checkin)->addDays($offset)->toDateString(),
                        'quantity' => (int) $detail->qty_room,
                        'unit_price' => null,
                        'created_at' => $created,
                        'updated_at' => $created,
                    ];
                }
            }

            $this->upsert($context, 'bookings', $bookings);
            $this->upsert($context, 'booking_rooms', $bookingRooms);
            $this->upsert($context, 'booking_nights', $nights, ['booking_room_id', 'date']);
            $this->upsert($context, 'payments', $payments);
            $this->upsert($context, 'booking_discounts', $discounts, ['booking_id', 'type']);
        });

        $context->report->read('booking_rooms', $details->count());
        $context->report->skip('booking_rooms', 'booking induknya tidak diimpor', $details->count() - $usedDetails);
    }

    /**
     * Detail booking lama per ID booking. Detail yatim (booking induknya sudah dihapus) dilewati.
     *
     * @return Collection<int, stdClass>
     */
    private function details(ImportContext $context): Collection
    {
        $orphans = $context->legacy->table('reservasi_detail AS d')
            ->leftJoin('reservasi AS r', 'r.id', '=', 'd.id_reservasi')
            ->whereNull('r.id')
            ->count();

        $context->report->read('booking_rooms', $orphans);
        $context->report->skip('booking_rooms', 'detail yatim: booking induknya sudah dihapus', $orphans);

        $details = $context->legacy->table('reservasi_detail AS d')
            ->join('reservasi AS r', 'r.id', '=', 'd.id_reservasi')
            ->orderBy('d.id')
            ->get(['d.*', 'r.hotel_id']);

        $duplicates = $details->count() - $details->unique('id_reservasi')->count();
        $context->report->skip('booking_rooms', 'booking dengan lebih dari satu detail; yang pertama dipakai', $duplicates);

        return $details->unique('id_reservasi')->keyBy(static fn (stdClass $detail): int => (int) $detail->id_reservasi);
    }

    /**
     * Detail yang menunjuk kamar yang sudah dihapus: kamarnya dibuat ulang sebagai baris terhapus,
     * supaya riwayat booking tetap utuh tanpa memunculkan kamar itu di situs.
     *
     * @param  Collection<int, stdClass>  $details
     */
    private function restoreDeletedRooms(ImportContext $context, Collection $details): void
    {
        $existing = $context->target->table('rooms')->pluck('id')->flip();
        $types = $context->target->table('room_types')->orderBy('id')->get(['id', 'hotel_id'])->unique('hotel_id')->keyBy('hotel_id');
        $now = now();
        $rows = [];

        foreach ($details as $detail) {
            $roomId = (int) $detail->id_room;
            $type = $types->get((int) $detail->hotel_id);

            if ($existing->has($roomId) || isset($rows[$roomId]) || $type === null) {
                continue;
            }

            $rows[$roomId] = [
                'id' => $roomId,
                'hotel_id' => (int) $detail->hotel_id,
                'room_type_id' => (int) $type->id,
                'name' => "Kamar terhapus (ID {$roomId})",
                'capacity' => 0,
                'bed_type' => (ImportCatalogAndRates::bedType($detail->bed_type) ?? BedType::Double)->value,
                'base_price' => 0,
                'total_units' => 0,
                'is_active' => false,
                'deleted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $context->report->listed('kamar_terhapus_dibuat_ulang', $roomId);
        }

        $this->upsert($context, 'rooms', array_values($rows));
    }

    /**
     * Kode booking harus unik. Kode ganda di data lama: baris yang lebih baru diberi akhiran.
     *
     * @param  array<string, true>  $seen
     */
    private function uniqueCode(ImportContext $context, string $code, int $id, array &$seen): string
    {
        $code = trim($code) === '' ? 'LAMA-'.$id : trim($code);
        $unique = $code;

        for ($suffix = 2; isset($seen[strtolower($unique)]); $suffix++) {
            $unique = $code.'-'.$suffix;
        }

        if ($unique !== $code) {
            $context->report->skip('bookings', 'kode booking ganda; diberi akhiran');
            $context->report->listed('kode_booking_ganda', $id);
        }

        $seen[strtolower($unique)] = true;

        return $unique;
    }

    /**
     * @return array<string, mixed>
     */
    private function payment(ImportContext $context, stdClass $row, int $id, string $code, BookingStatus $status, int $amount, string $created): array
    {
        $context->report->read('payments', 1);
        $invoice = $this->text($row->transaction_id);
        $reference = null;

        if ($invoice === null) {
            $context->report->skip('payments', 'tanpa nomor transaksi; nomor invoice dikosongkan');
        } elseif ($code !== trim((string) $row->kode_unik)) {
            // Nomor invoice lama sama dengan kode booking, jadi kode ganda berarti invoice ganda.
            // Nomor aslinya disimpan utuh di gateway_reference.
            $reference = $invoice;
            $invoice = $code;
        }

        $type = strtolower(trim((string) $row->payment_type));

        return [
            'id' => $id,
            'booking_id' => $id,
            'gateway' => GatewayCode::Doku->value,
            'invoice_number' => $invoice,
            'amount' => $amount,
            'status' => match ($status) {
                BookingStatus::Paid => PaymentStatus::Paid->value,
                BookingStatus::Pending => PaymentStatus::Pending->value,
                BookingStatus::Expired => PaymentStatus::Expired->value,
                default => PaymentStatus::Failed->value,
            },
            'method' => in_array($type, ['va', 'cstore'], true) ? $type : null,
            'checkout_url' => $this->text($row->payment_url),
            'gateway_reference' => $reference,
            'expires_at' => $this->timestamp($row->date_expayed),
            'created_at' => $created,
            'updated_at' => $this->timestamp($row->updated_at) ?? $created,
        ];
    }

    private function status(string $legacy): BookingStatus
    {
        return match (trim($legacy)) {
            'Berhasil', 'Berhasil - Unsettled' => BookingStatus::Paid,
            'Pending' => BookingStatus::Pending,
            'Expired' => BookingStatus::Expired,
            default => BookingStatus::Failed,
        };
    }
}
