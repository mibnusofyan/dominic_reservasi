<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->freezeSecond();
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);

    Permission::findOrCreate('bookings.manage', 'staff');
    Role::findOrCreate('staf-booking', 'staff')->syncPermissions(['bookings.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-booking');
    $this->staff->hotels()->attach($this->hotel);
    $this->export = 'http://localhost/admin/bookings/export';
});

/**
 * Isi lembar pertama berkas Excel yang diunduh, dengan nilai mentahnya (tanggal sebagai angka tanggal Excel).
 *
 * @return list<list<mixed>>
 */
function exportedRows(TestResponse $response): array
{
    return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
}

function excelDate(mixed $value, string $format = 'Y-m-d'): string
{
    return Date::excelToDateTimeObject((float) $value)->format($format);
}

it('mengekspor semua booking hotel aktif yang cocok dengan filter, dengan kolom yang diminta hotel', function (): void {
    $checkIn = CarbonImmutable::today()->addDays(10);
    $suiteType = RoomType::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Suite']);
    $suite = roomFor($this->hotel, ['name' => 'Suite Keluarga', 'room_type_id' => $suiteType->id]);

    $older = bookNights($this->room, [$checkIn->toDateString(), $checkIn->addDay()->toDateString()], 2, BookingStatus::Paid);
    $older->forceFill(['code' => 'DM-EKS001', 'guest_name' => 'Siti Aminah', 'total' => 1_200_000, 'payment_fee' => 4_500, 'created_at' => '2026-11-01 09:15:00'])->save();
    $newer = bookNights($suite, [$checkIn->addDays(5)->toDateString()], 1, BookingStatus::Paid);
    $newer->forceFill(['code' => 'DM-EKS002', 'guest_name' => 'Budi Santoso', 'total' => 900_000])->save();
    $pending = bookNights($this->room, [$checkIn->addDays(7)->toDateString()], 1, BookingStatus::Pending);
    $pending->forceFill(['code' => 'DM-EKS003'])->save();
    $foreign = bookNights(roomFor($this->other), [$checkIn->toDateString()], 1, BookingStatus::Paid);
    $foreign->forceFill(['code' => 'DUA-EKS004'])->save();

    $response = $this->actingAs($this->staff, 'staff')->get($this->export.'?status=paid');
    $response->assertOk()->assertDownload('booking-DM-'.now()->format('Y-m-d').'.xlsx');

    $rows = exportedRows($response);
    expect($rows[0])->toBe(['No', 'Nama tamu', 'Kode', 'Tanggal booking', 'Durasi (malam)', 'Tipe kamar', 'Check-in', 'Check-out', 'Total', 'Status bayar', 'Jumlah kamar'])
        ->and($rows)->toHaveCount(3)
        // Terbaru lebih dulu, seperti daftar booking.
        ->and([$rows[1][0], $rows[1][2], $rows[1][5]])->toEqual([1, 'DM-EKS002', 'Suite'])
        ->and(array_column($rows, 2))->not->toContain('DM-EKS003')
        ->and(array_column($rows, 2))->not->toContain('DUA-EKS004');

    [$number, $name, $code, $created, $nights, $type, $in, $out, $total, $status, $rooms] = $rows[2];
    expect([$number, $name, $code, $nights, $type, $total, $status, $rooms])->toEqual([2, 'Siti Aminah', 'DM-EKS001', 2, 'Deluxe', 1_204_500, 'Lunas', 2])
        ->and(excelDate($created, 'Y-m-d H:i'))->toBe('2026-11-01 09:15')
        ->and(excelDate($in))->toBe($checkIn->toDateString())
        ->and(excelDate($out))->toBe($checkIn->addDays(2)->toDateString());

    // Tanpa filter: semua booking hotel aktif, termasuk yang menunggu, tetap tanpa booking hotel lain.
    $all = exportedRows($this->actingAs($this->staff, 'staff')->get($this->export));
    expect(array_column(array_slice($all, 1), 2))->toBe(['DM-EKS003', 'DM-EKS002', 'DM-EKS001']);
});

it('menautkan ekspor dengan filter yang sedang dipakai, tanpa nomor halaman', function (): void {
    bookNights($this->room, [CarbonImmutable::today()->addDays(3)->toDateString()], 1, BookingStatus::Paid);

    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin/bookings?status=paid&q=uji&page=2')
        ->assertSee('href="'.e($this->export.'?status=paid&q=uji').'"', false);

    // Daftar yang kosong tidak menawarkan ekspor.
    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin/bookings?status=cancelled')
        ->assertDontSee('Ekspor Excel');
});

it('membuka ekspor hanya untuk staf yang punya hak booking', function (): void {
    $this->get($this->export)->assertRedirect(route('admin.login'));

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get($this->export)->assertForbidden();
});
