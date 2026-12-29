<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Inventory\RoomRate;
use Illuminate\Support\Collection;
use SplFileObject;

/**
 * Inventaris sintetis v1 untuk database tes kosong. CSV yang sama dibagikan ke penguji.
 */
final class ChatbotInventory
{
    public static function seed(): void
    {
        $file = new SplFileObject(base_path('docs/chatbot/data/inventaris-dua-hotel-v1.csv'));
        $columns = $file->fgetcsv(escape: '');
        $rows = collect();

        while (! $file->eof()) {
            $values = $file->fgetcsv(escape: '');
            if ($values !== false && $values !== [null]) {
                $rows->push(array_combine($columns, $values));
            }
        }

        foreach ($rows->groupBy('hotel_id') as $hotelId => $inventory) {
            $first = $inventory->first();
            $hotel = Hotel::factory()->create([
                'id' => (int) $hotelId,
                'code' => $first['kode_hotel'],
                'name' => $first['nama_hotel'],
                'is_active' => true,
            ]);

            foreach ($inventory->where('jenis', 'kamar')->groupBy('room_id') as $nights) {
                self::seedRoom($hotel, $nights);
            }

            foreach ($inventory->where('jenis', 'extra_bed') as $night) {
                ExtrabedRate::query()->create([
                    'hotel_id' => $hotel->id,
                    'date' => $night['tanggal'],
                    'price' => (int) $night['tarif_idr'],
                    'allotment' => (int) $night['jatah'],
                ]);
            }
        }
    }

    /** @param Collection<int, array<string, string>> $nights */
    private static function seedRoom(Hotel $hotel, Collection $nights): void
    {
        $first = $nights->first();
        $room = Room::query()->forceCreate([
            'id' => (int) $first['room_id'],
            'hotel_id' => $hotel->id,
            'room_type_id' => roomTypeFor($hotel, $first['nama_varian'])->id,
            'name' => $first['nama_varian'],
            'capacity' => (int) $first['kapasitas'],
            'bed_type' => $first['tipe_ranjang'],
            'allows_extrabed' => (bool) (int) $first['izin_extra_bed'],
            'total_units' => (int) $nights->max('jatah'),
            'base_price' => (int) $nights->max('tarif_idr'),
            'is_active' => true,
        ]);

        foreach ($nights as $night) {
            if ($night['tarif_idr'] !== '') {
                RoomRate::query()->create([
                    'room_id' => $room->id,
                    'date' => $night['tanggal'],
                    'price' => (int) $night['tarif_idr'],
                    'allotment' => (int) $night['jatah'],
                ]);
            }

            // Satu booking lunas sintetis per baris yang memegang stok pada malam tersebut.
            if ((int) $night['kamar_dipegang'] > 0) {
                bookNights($room, [$night['tanggal']], (int) $night['kamar_dipegang'], BookingStatus::Paid, (int) $night['extra_bed_dipegang']);
            }
        }
    }
}
