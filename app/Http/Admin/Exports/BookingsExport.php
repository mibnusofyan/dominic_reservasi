<?php

declare(strict_types=1);

namespace App\Http\Admin\Exports;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingRoom;
use App\Http\Admin\StatusBadge;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Ekspor Excel daftar booking (matriks fitur E-06): kolom ekspor lama (nama, kode, tanggal booking, durasi, tipe kamar,
 * check-in, check-out, total, status bayar) ditambah jumlah kamar, sesuai jawaban hotel untuk pertanyaan 10. Telepon dan
 * email tamu tidak ikut. Tanggal ditulis sebagai tanggal Excel dan total sebagai angka, supaya bisa diurutkan dan
 * dijumlahkan.
 *
 * Lebar kolom tetap, bukan dihitung dari isi: menghitungnya untuk ribuan baris menambah waktu ekspor sekitar 70%.
 */
final class BookingsExport implements FromQuery, WithColumnFormatting, WithColumnWidths, WithHeadings, WithMapping
{
    private int $number = 0;

    /**
     * @param  Builder<Booking>  $query  booking yang cocok dengan filter, dengan relasi rooms.room.roomType
     */
    public function __construct(private readonly Builder $query) {}

    /**
     * @return Builder<Booking>
     */
    public function query(): Builder
    {
        return $this->query;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['No', 'Nama tamu', 'Kode', 'Tanggal booking', 'Durasi (malam)', 'Tipe kamar', 'Check-in', 'Check-out', 'Total', 'Status bayar', 'Jumlah kamar'];
    }

    /**
     * @param  Booking  $row
     * @return list<mixed>
     */
    public function map(mixed $row): array
    {
        // Tipe kamar dari kamar yang dipesan; bila kamarnya tidak punya tipe, nama kamar di booking.
        $types = $row->rooms
            ->map(fn (BookingRoom $line): string => $line->room->roomType->name ?? $line->room_name)
            ->unique()
            ->implode(', ');

        return [
            ++$this->number,
            $row->guest_name,
            $row->code,
            $row->created_at !== null ? Date::dateTimeToExcel($row->created_at) : null,
            (int) $row->check_in_date->diffInDays($row->check_out_date),
            $types,
            Date::dateTimeToExcel($row->check_in_date),
            Date::dateTimeToExcel($row->check_out_date),
            $row->total + $row->payment_fee,
            StatusBadge::booking($row->status)[0],
            (int) $row->rooms->sum('quantity'),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 6, 'B' => 28, 'C' => 14, 'D' => 17, 'E' => 14, 'F' => 22, 'G' => 12, 'H' => 12, 'I' => 14, 'J' => 16, 'K' => 13];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'D' => 'dd/mm/yyyy hh:mm',
            'G' => 'dd/mm/yyyy',
            'H' => 'dd/mm/yyyy',
            'I' => '#,##0',
        ];
    }
}
