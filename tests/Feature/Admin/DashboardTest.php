<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Event;
use App\Domain\Catalog\Promo;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00'));
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Double']);
    $this->otherRoom = roomFor($this->other);
    $this->admin = Staff::factory()->superAdmin()->create();
});

/**
 * Booking dengan tanggal booking, total, dan biaya admin tertentu.
 */
function dashboardBooking(Room $room, BookingStatus $status, string $createdAt, string $checkIn, int $total = 0, int $fee = 0): Booking
{
    $booking = bookNights($room, [$checkIn], 1, $status);
    $booking->forceFill(['total' => $total, 'payment_fee' => $fee, 'created_at' => $createdAt])->save();

    return $booking;
}

/**
 * Satu kartu angka utuh, termasuk tautannya, menurut labelnya; kosong bila kartunya tidak ada.
 */
function dashboardCard(string $html, string $label): string
{
    foreach (explode('<li>', $html) as $part) {
        if (str_contains($part, '<span class="block text-sm text-slate-600">'.$label.'</span>')) {
            return Str::before($part, '</li>');
        }
    }

    return '';
}

it('menampilkan angka hotel aktif saja', function (): void {
    // Booking: dua lunas bulan ini (satu check-in hari ini), satu lunas bulan lalu, satu menunggu bayar, satu kedaluwarsa, dan
    // satu dibatalkan; yang tidak lunas juga check-in hari ini.
    dashboardBooking($this->room, BookingStatus::Paid, '2026-12-01 00:00:00', '2026-12-20', 1_500_000, 5_000);
    $checkIn = dashboardBooking($this->room, BookingStatus::Paid, '2026-12-09 15:00:00', '2026-12-10', 900_000);
    dashboardBooking($this->room, BookingStatus::Paid, '2026-11-30 23:59:59', '2026-12-15', 700_000);
    dashboardBooking($this->room, BookingStatus::Pending, '2026-12-10 09:00:00', '2026-12-12', 400_000);
    $expired = dashboardBooking($this->room, BookingStatus::Expired, '2026-12-05 09:00:00', '2026-12-10', 400_000);
    dashboardBooking($this->room, BookingStatus::Expired, '2026-12-07 09:00:00', '2026-12-12', 400_000);
    $cancelled = dashboardBooking($this->room, BookingStatus::Cancelled, '2026-12-06 09:00:00', '2026-12-10', 400_000);
    dashboardBooking($this->otherRoom, BookingStatus::Paid, '2026-12-08 09:00:00', '2026-12-10', 2_000_000);
    $otherPending = dashboardBooking($this->otherRoom, BookingStatus::Pending, '2026-12-08 09:00:00', '2026-12-11', 2_000_000);

    // Ulasan langsung pada booking yang sudah ada, supaya hitungan booking di atas tidak berubah.
    foreach ([[$expired, ReviewStatus::Pending], [$cancelled, ReviewStatus::Published], [$otherPending, ReviewStatus::Pending]] as [$booking, $status]) {
        Review::query()->create(['booking_id' => $booking->id, 'member_id' => $booking->member_id, 'hotel_id' => $booking->hotel_id, 'rating' => 5, 'status' => $status]);
    }

    // Kamar: satu aktif, satu nonaktif, dan satu yang sudah dihapus.
    roomFor($this->hotel, ['is_active' => false]);
    roomFor($this->hotel, ['is_active' => true])->delete();

    Promo::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Promo Satu']);
    Promo::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Promo Dua']);
    Promo::query()->create(['hotel_id' => $this->other->id, 'name' => 'Promo Lain']);

    // Event: berakhir hari ini dan mulai minggu depan dihitung; sudah lewat dan tanpa tanggal tidak.
    foreach ([['2026-12-01', '2026-12-10'], ['2026-12-17', null], ['2026-11-01', '2026-12-09'], [null, null]] as [$start, $end]) {
        Event::query()->create(['hotel_id' => $this->hotel->id, 'title' => 'Event', 'starts_on' => $start, 'ends_on' => $end]);
    }
    Event::query()->create(['hotel_id' => $this->other->id, 'title' => 'Event Lain', 'starts_on' => '2026-12-20']);

    $html = $this->actingAs($this->admin, 'staff')->get('/admin')
        ->assertOk()
        ->assertSee('<title>Dashboard — Panel Admin</title>', false)
        ->assertSeeInOrder(['Anda sedang mengelola', 'Hotel Satu', 'Angka per', '10 Desember 2026.'])
        ->assertDontSee('Belum ada modul yang bisa Anda buka')
        ->getContent();

    $card = fn (string $label): string => dashboardCard($html, $label);
    expect($card('Booking lunas bulan ini'))->toContain('>2</span>')->toContain('Senilai Rp2.405.000, dihitung dari tanggal booking.')
        ->toContain('href="'.e(route('admin.bookings.index', ['status' => 'paid', 'date' => 'created', 'from' => '2026-12-01', 'to' => '2026-12-10'])).'"')
        ->and($card('Menunggu bayar'))->toContain('>1</span>')
        ->toContain('href="'.e(route('admin.bookings.index', ['status' => 'pending'])).'"')
        ->and($card('Check-in hari ini'))->toContain('>1</span>')->toContain('Booking lunas yang check-in 10 Desember 2026.')
        ->toContain('href="'.e(route('admin.bookings.index', ['status' => 'paid', 'date' => 'check_in', 'from' => '2026-12-10', 'to' => '2026-12-10'])).'"')
        ->and($card('Kamar aktif'))->toContain('>1</span>')->toContain('Ditambah 1 kamar nonaktif.')
        ->toContain('href="'.route('admin.rooms.index').'"')
        ->and($card('Promo'))->toContain('>2</span>')->toContain('href="'.route('admin.promos.index').'"')
        ->and($card('Event mendatang'))->toContain('>2</span>')->toContain('Dari 4 event; event tanpa tanggal tidak dihitung.')
        ->toContain('href="'.route('admin.events.index').'"')
        ->and($card('Ulasan menunggu moderasi'))->toContain('>1</span>')
        ->toContain('href="'.e(route('admin.reviews.index', ['status' => 'pending'])).'"');

    // Booking lunas terbaru: hotel ini saja, terbaru lebih dulu.
    $table = Str::after($html, 'Booking lunas terbaru</caption>');
    expect($table)->toContain('href="'.e(route('admin.bookings.show', ['code' => $checkIn->code])).'"')
        ->toContain('10 Des 2026 – 11 Des 2026')
        ->toContain('Deluxe Double × 1')
        ->toContain('Rp900.000')
        ->not->toContain('Rp2.000.000')
        ->not->toContain('Rp400.000');
    expect(substr_count($table, '/admin/bookings/UJI-'))->toBe(3)
        ->and(strpos($table, 'Rp1.505.000'))->toBeGreaterThan((int) strpos($table, 'Rp900.000'))
        ->and(strpos($table, 'Rp700.000'))->toBeGreaterThan((int) strpos($table, 'Rp1.505.000'));
});

it('menampilkan bagian menurut hak staf', function (): void {
    Permissions::ensure(array_keys(Permissions::MODULES));
    $staffWith = function (array $permissions): Staff {
        $staff = Staff::factory()->create();
        $staff->givePermissionTo($permissions);
        $staff->hotels()->attach($this->hotel);

        return $staff;
    };
    dashboardBooking($this->room, BookingStatus::Paid, '2026-12-02 10:00:00', '2026-12-20', 1_000_000);

    $this->actingAs($staffWith(['rooms.manage']), 'staff')->get('/admin')
        ->assertOk()
        ->assertSee('Kamar aktif')
        ->assertDontSee('Booking lunas bulan ini')
        ->assertDontSee('Booking lunas terbaru')
        ->assertDontSee('Promo</span>', false)
        ->assertDontSee('Event mendatang')
        ->assertDontSee('Ulasan menunggu moderasi');

    $this->actingAs($staffWith(['bookings.manage']), 'staff')->get('/admin')
        ->assertOk()
        ->assertSeeInOrder(['Booking lunas bulan ini', 'Menunggu bayar', 'Check-in hari ini', 'Booking lunas terbaru', 'Rp1.000.000'])
        ->assertSee('href="'.e(route('admin.bookings.index', ['status' => 'paid'])).'"', false)
        ->assertDontSee('Kamar aktif');

    $this->actingAs($staffWith(['promos.manage', 'events.manage', 'reviews.manage']), 'staff')->get('/admin')
        ->assertOk()
        ->assertSeeInOrder(['Promo', 'Event mendatang', 'Ulasan menunggu moderasi'])
        ->assertDontSee('Booking lunas bulan ini')
        ->assertDontSee('Kamar aktif');

    // Hak di luar dashboard tetap dianggap punya modul, tanpa kartu.
    $this->actingAs($staffWith(['gallery.manage']), 'staff')->get('/admin')
        ->assertOk()
        ->assertDontSee('Belum ada modul yang bisa Anda buka')
        ->assertDontSee('aria-label="Ringkasan Hotel Satu"', false);

    $this->actingAs($staffWith([]), 'staff')->get('/admin')
        ->assertOk()
        ->assertSee('Belum ada modul yang bisa Anda buka di hotel ini. Hubungi super admin untuk mengatur posisi Anda.')
        ->assertDontSee('aria-label="Ringkasan Hotel Satu"', false)
        ->assertDontSee('Booking lunas terbaru');
});

it('memberi tahu staf yang punya hak tetapi belum ditugaskan ke hotel', function (): void {
    Permissions::ensure(['bookings.manage', 'rooms.manage']);
    $staff = Staff::factory()->create();
    $staff->givePermissionTo(['bookings.manage', 'rooms.manage']);

    $this->actingAs($staff, 'staff')->get('/admin')
        ->assertOk()
        ->assertSee('Akun Anda belum ditugaskan ke hotel mana pun. Hubungi super admin.')
        ->assertDontSee('Booking lunas bulan ini')
        ->assertDontSee('Anda sedang mengelola');
});

it('membatasi booking lunas terbaru pada 10', function (): void {
    foreach (range(1, 11) as $day) {
        dashboardBooking($this->room, BookingStatus::Paid, sprintf('2026-11-%02d 10:00:00', $day), '2026-12-20', $day * 100_000);
    }

    $table = Str::after($this->actingAs($this->admin, 'staff')->get('/admin')->getContent(), 'Booking lunas terbaru</caption>');

    expect(substr_count($table, '<tr class="hover:bg-slate-50">'))->toBe(10)
        ->and($table)->toContain('Rp1.100.000')
        ->not->toContain('>Rp100.000<');
});

it('menampilkan angka nol untuk hotel tanpa data', function (): void {
    $this->room->delete();

    $html = $this->actingAs($this->admin, 'staff')->get('/admin')->assertOk()->getContent();

    expect(dashboardCard($html, 'Booking lunas bulan ini'))->toContain('>0</span>')->toContain('Senilai Rp0,')
        ->and(dashboardCard($html, 'Kamar aktif'))->toContain('>0</span>')->toContain('Tidak ada kamar nonaktif.')
        ->and(dashboardCard($html, 'Event mendatang'))->toContain('Dari 0 event')
        ->and($html)->toContain('Belum ada booking lunas di hotel ini.');
});
