<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\SettleBooking;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua', 'code' => 'DUA']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);
    $this->otherRoom = roomFor($this->other, ['name' => 'Kamar Dua']);

    // Seperti role hasil impor: hak per modul, dan staf hanya ditugaskan ke hotelnya.
    Permission::findOrCreate('bookings.manage', 'staff');
    Role::findOrCreate('staf-booking', 'staff')->syncPermissions(['bookings.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-booking');
    $this->staff->hotels()->attach($this->hotel);
});

/**
 * Booking satu malam dengan data tamu tertentu.
 *
 * @param  array<string, mixed>  $attributes
 */
function adminBooking(Room $room, array $attributes = [], BookingStatus $status = BookingStatus::Paid, int $daysAhead = 10): Booking
{
    $booking = bookNights($room, [CarbonImmutable::today()->addDays($daysAhead)->toDateString()], 1, $status);
    $booking->forceFill($attributes + ['total' => 300_000])->save();

    return $booking;
}

it('menampilkan semua booking hotel aktif, terbaru lebih dulu, tanpa booking hotel lain', function (): void {
    $first = adminBooking($this->room, ['code' => 'DM-AAA111', 'guest_name' => 'Tamu Pertama', 'guest_phone' => '0811 1111 1111']);
    $second = adminBooking($this->room, ['code' => 'DM-BBB222', 'guest_name' => 'Tamu Kedua'], BookingStatus::Pending);
    $third = adminBooking($this->room, ['code' => 'DM-CCC333', 'guest_name' => 'Tamu Ketiga'], BookingStatus::Expired);
    $foreign = adminBooking($this->otherRoom, ['code' => 'DUA-XYZ999', 'guest_name' => 'Tamu Hotel Lain']);

    $this->actingAs($this->staff, 'staff')->get('/admin/bookings')
        ->assertOk()
        ->assertSee('<title>Booking — Panel Admin</title>', false)
        ->assertSee('3 booking')
        ->assertSeeInOrder([$third->code, 'Tamu Ketiga', 'Kedaluwarsa', $second->code, 'Tamu Kedua', 'Menunggu bayar',
            $first->code, 'Tamu Pertama', '0811 1111 1111', 'Deluxe Twin × 1', 'Lunas', 'Rp300.000'])
        ->assertSee('href="'.route('admin.bookings.show', ['code' => $first->code]).'"', false)
        ->assertDontSee($foreign->code)
        ->assertDontSee('Tamu Hotel Lain')
        ->assertDontSee('Hapus filter');
});

it('membagi daftar booking per 25 booking', function (): void {
    foreach (range(1, 26) as $number) {
        adminBooking($this->room, ['code' => sprintf('DM-HAL%02d', $number)]);
    }

    $this->actingAs($this->staff, 'staff')->get('/admin/bookings')
        ->assertSee('26 booking')
        ->assertSeeInOrder(['DM-HAL26', 'DM-HAL02'])
        ->assertDontSee('DM-HAL01')
        ->assertSee('page=2', false);
    $this->actingAs($this->staff, 'staff')->get('/admin/bookings?page=2')
        ->assertSee('DM-HAL01')
        ->assertDontSee('DM-HAL02');
});

it('mencari booking dengan kode, nama, email, atau telepon tamu', function (): void {
    $siti = adminBooking($this->room, ['code' => 'DM-SITI01', 'guest_name' => 'Siti Aminah', 'guest_email' => 'siti@example.test', 'guest_phone' => '0812-3456-7890']);
    $budi = adminBooking($this->room, ['code' => 'DM-BUDI02', 'guest_name' => 'Budi Santoso', 'guest_email' => 'budi@example.test', 'guest_phone' => '+62 857 1111 2222']);
    $search = fn (string $keyword) => $this->actingAs($this->staff, 'staff')->get('/admin/bookings?'.http_build_query(['q' => $keyword]));

    foreach (['siti', 'DM-SITI', 'siti@example', '081234567890', '6281234567890'] as $keyword) {
        $search($keyword)->assertSee($siti->code)->assertDontSee($budi->code)->assertSee('1 booking cocok dengan filter')->assertSee('Hapus filter');
    }
    foreach (['  Budi   Santoso ', '085711112222', '+62 857-1111-2222'] as $keyword) {
        $search($keyword)->assertSee($budi->code)->assertDontSee($siti->code);
    }
    // Tanda persen dan garis bawah dicari apa adanya, bukan sebagai pola.
    $search('%')->assertSee('Tidak ada booking yang cocok dengan filter ini.');
    $search('_')->assertSee('Tidak ada booking yang cocok dengan filter ini.');
});

it('menyaring status, tipe kamar, dan rentang tanggal', function (): void {
    $suiteType = RoomType::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Suite']);
    $suite = roomFor($this->hotel, ['name' => 'Suite Keluarga', 'room_type_id' => $suiteType->id]);
    $deluxe = adminBooking($this->room, ['code' => 'DM-DLX001'], BookingStatus::Paid, daysAhead: 10);
    $family = adminBooking($suite, ['code' => 'DM-STE002'], BookingStatus::Pending, daysAhead: 20);
    $older = adminBooking($this->room, ['code' => 'DM-OLD003', 'created_at' => '2026-10-05 21:30:00'], BookingStatus::Expired, daysAhead: 30);
    $list = fn (array $query) => $this->actingAs($this->staff, 'staff')->get('/admin/bookings?'.http_build_query($query));

    $list(['status' => 'pending'])->assertSee($family->code)->assertDontSee($deluxe->code)->assertDontSee($older->code);
    $list(['room_type' => $suiteType->id])->assertSee($family->code)->assertDontSee($deluxe->code)->assertDontSee($older->code)
        ->assertSee('<option value="'.$suiteType->id.'" selected>Suite</option>', false);

    $checkIn = CarbonImmutable::today()->addDays(20)->toDateString();
    $list(['date' => 'check_in', 'from' => $checkIn, 'to' => $checkIn])->assertSee($family->code)->assertDontSee($deluxe->code);
    $checkOut = CarbonImmutable::today()->addDays(11)->toDateString();
    $list(['date' => 'check_out', 'to' => $checkOut])->assertSee($deluxe->code)->assertDontSee($family->code)->assertDontSee($older->code);
    // Tanggal booking mencakup seluruh hari, dan rentang yang terbalik ditukar.
    $list(['date' => 'created', 'from' => '2026-10-05', 'to' => '2026-10-01'])->assertSee($older->code)->assertDontSee($deluxe->code)->assertDontSee($family->code);

    // Isian yang tidak sah diabaikan, jadi semua booking tetap tampil.
    $list(['status' => 'hilang', 'room_type' => 'abc', 'date' => 'kemarin', 'from' => '2026-02-31'])
        ->assertOk()
        ->assertSee('3 booking')
        ->assertDontSee('Hapus filter');
});

it('menampilkan rincian booking dengan harga per malam, potongan, riwayat tagihan, dan ulasan', function (): void {
    $member = Member::factory()->create(['first_name' => 'Siti', 'last_name' => 'Aminah', 'email' => 'siti@example.test']);
    $booking = bookNights($this->room, [CarbonImmutable::today()->subDays(3)->toDateString(), CarbonImmutable::today()->subDays(2)->toDateString()], 1, BookingStatus::Paid, member: $member);
    $booking->forceFill([
        'code' => 'DM-RINCI1', 'guest_name' => 'Siti Aminah', 'guest_email' => 'siti@example.test', 'guest_phone' => '0812 3456 7890',
        'room_subtotal' => 650_000, 'discount_total' => 50_000, 'total' => 600_000, 'payment_fee' => 4_500,
        'special_request' => 'Kamar bebas rokok', 'paid_at' => now(), 'review_invited_at' => now(),
    ])->save();
    $booking->nights()->orderBy('date')->get()->each(fn ($night, int $index) => $night->update(['unit_price' => [300_000, 350_000][$index]]));
    usePromo($booking, promoCode());
    $booking->payments()->create(['gateway' => GatewayCode::Doku, 'invoice_number' => 'DM-RINCI1-A', 'amount' => 604_500, 'status' => PaymentStatus::Expired]);
    $booking->payments()->create(['gateway' => GatewayCode::Doku, 'invoice_number' => 'DM-RINCI1-B', 'amount' => 604_500, 'status' => PaymentStatus::Paid,
        'method' => 'VIRTUAL_ACCOUNT_BCA', 'paid_amount' => 604_500, 'paid_at' => now(), 'gateway_reference' => 'REF-778899']);
    Review::query()->create(['booking_id' => $booking->id, 'member_id' => $member->id, 'hotel_id' => $this->hotel->id, 'rating' => 4,
        'comment' => 'Kamar bersih.', 'status' => ReviewStatus::Pending]);

    // Alamat lengkap tanpa port, supaya tautan invoice ke situs hotel memakai skema dan port yang sama.
    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin/bookings/DM-RINCI1')
        ->assertOk()
        ->assertSee('<title>Booking DM-RINCI1 — Panel Admin</title>', false)
        ->assertSeeInOrder(['Lunas', 'Unduh invoice (PDF)', 'Siti Aminah', 'siti@example.test', '0812 3456 7890', 'Siti Aminah',
            'Deluxe Twin × 1', 'Kamar bebas rokok'])
        ->assertSee('href="http://satu.dominicgroups.test/invoices/DM-RINCI1?signature=', false)
        ->assertSeeInOrder(['Deluxe Twin, malam', 'Rp300.000', 'Deluxe Twin, malam', 'Rp350.000', 'Kode HEMAT50', '– Rp50.000',
            'Biaya admin', 'Rp4.500', 'Total tagihan', 'Rp604.500'])
        // Tagihan terbaru lebih dulu.
        ->assertSeeInOrder(['DM-RINCI1-B', 'Ref. REF-778899', 'Doku', 'Lunas', 'Virtual Account BCA', 'DM-RINCI1-A', 'Kedaluwarsa'])
        ->assertDontSee('tanpa melunasi booking')
        ->assertSeeInOrder(['Undangan ulasan', 'Ulasan tamu', '4 dari 5', 'Menunggu moderasi', 'Kamar bersih.']);
});

it('menandai pembayaran yang diterima Doku tanpa melunasi booking', function (): void {
    $booking = adminBooking($this->room, ['code' => 'DM-TELAT1'], BookingStatus::Expired);
    $payment = $booking->payments()->create(['gateway' => GatewayCode::Doku, 'invoice_number' => 'DM-TELAT1', 'amount' => 300_000,
        'status' => PaymentStatus::Expired]);
    app(SettleBooking::class)->unsettled($payment, 300_000, 'VIRTUAL_ACCOUNT_BCA');

    $this->actingAs($this->staff, 'staff')->get('/admin/bookings/DM-TELAT1')
        ->assertOk()
        ->assertSeeInOrder(['DM-TELAT1', 'Doku', 'Rp300.000', 'Kedaluwarsa',
            'Pembayaran diterima Doku tanpa melunasi booking. Periksa dan kembalikan dana bila perlu.', 'Virtual Account BCA'])
        ->assertSeeInOrder(['Pembayaran diterima tanpa melunasi booking', 'Tagihan DM-TELAT1', 'Rp300.000', 'Virtual Account BCA']);
});

it('menulis metode bayar dengan nama yang mudah dibaca dan kode baru apa adanya, tanpa mengubah kode tersimpan', function (): void {
    $booking = adminBooking($this->room, ['code' => 'DM-METODE1'], BookingStatus::Expired);
    $qris = $booking->payments()->create(['gateway' => GatewayCode::Doku, 'invoice_number' => 'DM-METODE1-A', 'amount' => 300_000,
        'status' => PaymentStatus::Expired]);
    $unknown = $booking->payments()->create(['gateway' => GatewayCode::Doku, 'invoice_number' => 'DM-METODE1-B', 'amount' => 300_000,
        'status' => PaymentStatus::Expired]);
    app(SettleBooking::class)->unsettled($qris, 300_000, 'QRIS_DOKU');
    app(SettleBooking::class)->unsettled($unknown, 300_000, 'KANAL_BARU_DOKU');

    $this->actingAs($this->staff, 'staff')->get('/admin/bookings/DM-METODE1')
        ->assertOk()
        // Riwayat tagihan (terbaru lebih dulu), lalu riwayat status.
        ->assertSeeInOrder(['DM-METODE1-B', 'KANAL_BARU_DOKU', 'DM-METODE1-A', 'QRIS (Doku)'])
        ->assertSeeInOrder(['Tagihan DM-METODE1-A', 'Rp300.000', 'QRIS (Doku)'])
        ->assertSeeInOrder(['Tagihan DM-METODE1-B', 'Rp300.000', 'KANAL_BARU_DOKU'])
        ->assertDontSee('QRIS_DOKU');

    expect($qris->fresh()?->method)->toBe('QRIS_DOKU')
        ->and($unknown->fresh()?->method)->toBe('KANAL_BARU_DOKU');
});

it('kembali ke daftar booking dengan filter yang tadi dipakai', function (): void {
    $booking = adminBooking($this->room, ['code' => 'DM-BALIK1']);
    $filtered = 'http://localhost/admin/bookings?status=paid&q=balik';

    $this->actingAs($this->staff, 'staff')->withHeader('referer', $filtered)->get('http://localhost/admin/bookings/'.$booking->code)
        ->assertSee('href="'.e($filtered).'"', false);
    // Dari halaman lain, tautannya ke daftar tanpa filter.
    $this->actingAs($this->staff, 'staff')->withHeader('referer', 'http://localhost/admin')->get('http://localhost/admin/bookings/'.$booking->code)
        ->assertSee('href="http://localhost/admin/bookings"', false);
    $this->actingAs($this->staff, 'staff')->withHeader('referer', 'https://contoh.test/admin/bookings?q=x')->get('http://localhost/admin/bookings/'.$booking->code)
        ->assertSee('href="http://localhost/admin/bookings"', false)
        ->assertDontSee('contoh.test');
});

it('hanya membuka booking hotel yang sedang dikelola staf', function (): void {
    $own = adminBooking($this->room, ['code' => 'DM-MILIK1']);
    $foreign = adminBooking($this->otherRoom, ['code' => 'DUA-LAIN1']);

    $this->actingAs($this->staff, 'staff')->get('/admin/bookings/'.$own->code)->assertOk();
    $this->actingAs($this->staff, 'staff')->get('/admin/bookings/'.$foreign->code)->assertNotFound();

    // Staf yang ditugaskan ke dua hotel hanya melihat booking hotel aktifnya, lalu booking hotel lain setelah berganti.
    $this->staff->hotels()->attach($this->other);
    $this->actingAs($this->staff, 'staff')->get('/admin/bookings/'.$foreign->code)->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put('/admin/active-hotel', ['hotel_id' => $this->other->id]);
    $this->actingAs($this->staff, 'staff')->get('/admin/bookings/'.$foreign->code)->assertOk();
    $this->actingAs($this->staff, 'staff')->get('/admin/bookings')->assertSee($foreign->code)->assertDontSee($own->code);
    $this->actingAs($this->staff, 'staff')->get('/admin/bookings/'.$own->code)->assertNotFound();
});

it('membuka modul booking hanya untuk staf yang punya haknya', function (): void {
    $this->get('/admin/bookings')->assertRedirect(route('admin.login'));

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get('/admin/bookings')->assertForbidden();
    $this->actingAs($plain, 'staff')->get('/admin')->assertOk()->assertDontSee(route('admin.bookings.index'));

    $unassigned = Staff::factory()->create();
    $unassigned->assignRole('staf-booking');
    $this->actingAs($unassigned, 'staff')->get('/admin/bookings')->assertForbidden();

    $admin = Staff::factory()->superAdmin()->create();
    $this->actingAs($admin, 'staff')->get('/admin/bookings')
        ->assertOk()
        ->assertSeeInOrder(['href="'.route('admin.bookings.index').'"', 'aria-current="page"', '>', 'Booking'], false);
});
