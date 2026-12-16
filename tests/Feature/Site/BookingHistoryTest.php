<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentStatus;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->other = Hotel::factory()->withDomain('dua.dominicgroups.test')->create(['name' => 'Hotel Dua', 'code' => 'DUA']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);
    $this->otherRoom = roomFor($this->other, ['name' => 'Kamar Dua']);
    $this->member = Member::factory()->create();
    $this->base = 'http://satu.dominicgroups.test';
});

/**
 * Booking satu malam senilai Rp300.000.
 */
function historyBooking(Room $room, Member $member, BookingStatus $status, int $daysAhead = 10): Booking
{
    $booking = bookNights($room, [CarbonImmutable::today()->addDays($daysAhead)->toDateString()], 1, $status, member: $member);
    $booking->update(['total' => 300_000]);

    return $booking;
}

it('meminta tamu masuk sebelum membuka riwayat booking', function (): void {
    $this->get($this->base.'/bookings')->assertRedirect($this->base.'/login');
});

it('menampilkan booking milik member di semua hotel, terbaru lebih dulu, dengan tautan ke situs hotelnya', function (): void {
    $paid = historyBooking($this->room, $this->member, BookingStatus::Paid);
    $pending = historyBooking($this->otherRoom, $this->member, BookingStatus::Pending);
    $pending->payments()->create([
        'gateway' => GatewayCode::Fake, 'invoice_number' => $pending->code, 'amount' => 300_000, 'status' => PaymentStatus::Pending,
        'checkout_url' => 'http://dua.dominicgroups.test/payments/fake/'.$pending->code,
    ]);
    $foreign = historyBooking($this->room, Member::factory()->create(), BookingStatus::Paid);

    $this->actingAs($this->member, 'member')->get('http://dominicgroups.test/bookings')
        ->assertOk()
        ->assertSee('<title>Booking saya', false)
        ->assertSeeInOrder(['Hotel Dua', 'Kamar Dua × 1', $pending->code, 'Menunggu pembayaran', 'Rp300.000', 'Bayar sekarang',
            'Hotel Satu', 'Deluxe Twin × 1', $paid->code, 'Lunas', 'Rp300.000'])
        ->assertSee('href="http://dua.dominicgroups.test/payments/fake/'.$pending->code.'"', false)
        ->assertSee('href="http://dua.dominicgroups.test/bookings/'.$pending->code.'"', false)
        ->assertSee('href="http://satu.dominicgroups.test/bookings/'.$paid->code.'"', false)
        ->assertDontSee($foreign->code);
});

it('menampilkan keadaan kosong dan membagi riwayat per halaman', function (): void {
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings')
        ->assertOk()
        ->assertSee('Anda belum punya booking.');

    $codes = collect(range(1, 11))->map(fn (int $day): string => historyBooking($this->room, $this->member, BookingStatus::Expired, $day)->code);

    $this->actingAs($this->member, 'member')->get($this->base.'/bookings')
        ->assertSee($codes->last())
        ->assertDontSee($codes->first())
        ->assertSee('page=2', false);
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings?page=2')
        ->assertSee($codes->first())
        ->assertDontSee($codes->last());
});

it('menautkan riwayat booking dari menu akun dan dari halaman booking', function (): void {
    $booking = historyBooking($this->room, $this->member, BookingStatus::Expired);

    $this->actingAs($this->member, 'member')->get($this->base.'/')
        ->assertSee('href="'.$this->base.'/bookings"', false)
        ->assertSee('Booking saya');
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$booking->code)
        ->assertOk()
        ->assertSee('href="'.$this->base.'/bookings"', false)
        ->assertSeeInOrder(['Booking saya', $booking->code])
        ->assertDontSee('Unduh invoice');
});

it('menampilkan booking menunggu yang lewat batas bayar sebagai kedaluwarsa tanpa tombol bayar, sebelum bookings:expire berjalan', function (int $secondsFromNow): void {
    $this->freezeSecond();
    $checkoutUrl = 'http://satu.dominicgroups.test/payments/fake/lewat';
    $pending = historyBooking($this->room, $this->member, BookingStatus::Pending);
    $pending->update(['expires_at' => now()->addSeconds($secondsFromNow)]);
    $pending->payments()->create([
        'gateway' => GatewayCode::Fake,
        'invoice_number' => $pending->code,
        'amount' => 300_000,
        'status' => PaymentStatus::Pending,
        'checkout_url' => $checkoutUrl,
        'expires_at' => $pending->expires_at,
    ]);

    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$pending->code)
        ->assertOk()
        ->assertSee('Kedaluwarsa')
        ->assertSee('Batas pembayaran sudah lewat, jadi kamar tidak lagi ditahan.')
        ->assertDontSee('Menunggu pembayaran')
        ->assertDontSee('Bayar sekarang')
        ->assertDontSee('Sudah membayar?')
        ->assertDontSee($checkoutUrl, false);

    $this->actingAs($this->member, 'member')->get('http://dominicgroups.test/bookings')
        ->assertOk()
        ->assertSeeInOrder([$pending->code, 'Kedaluwarsa', 'Rp300.000'])
        ->assertDontSee('Menunggu pembayaran')
        ->assertDontSee('Bayar sekarang')
        ->assertDontSee($checkoutUrl, false);

    // Status di database tetap menunggu sampai bookings:expire memeriksa status terakhir ke Doku.
    expect($pending->fresh()?->status)->toBe(BookingStatus::Pending);
})->with([
    'tepat pada batas bayar' => 0,
    'lewat batas bayar' => -1,
]);

it('tetap menampilkan tombol bayar sebelum batas bayar lewat dan status lunas walau batas bayar sudah lewat', function (): void {
    $this->freezeSecond();
    $checkoutUrl = 'http://satu.dominicgroups.test/payments/fake/aktif';
    $pending = historyBooking($this->room, $this->member, BookingStatus::Pending);
    $pending->update(['expires_at' => now()->addSecond()]);
    $pending->payments()->create([
        'gateway' => GatewayCode::Fake,
        'invoice_number' => $pending->code,
        'amount' => 300_000,
        'status' => PaymentStatus::Pending,
        'checkout_url' => $checkoutUrl,
        'expires_at' => $pending->expires_at,
    ]);

    $paid = historyBooking($this->room, $this->member, BookingStatus::Paid);
    $paid->update(['expires_at' => now()->subHour()]);

    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$pending->code)
        ->assertOk()
        ->assertSee('Menunggu pembayaran')
        ->assertSee('Bayar sekarang')
        ->assertSee('href="'.$checkoutUrl.'"', false);

    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$paid->code)
        ->assertOk()
        ->assertSee('Lunas')
        ->assertDontSee('Kedaluwarsa');
});

it('mengalihkan alamat riwayat, detail, dan invoice booking situs lama', function (): void {
    $this->get($this->base.'/history')->assertStatus(301)->assertRedirect($this->base.'/bookings');
    $this->get('http://dominicgroups.test/history')->assertStatus(301)->assertRedirect('http://dominicgroups.test/bookings');
    $this->get($this->base.'/detail-booking/DM-01234')->assertStatus(301)->assertRedirect($this->base.'/bookings/DM-01234');
    $this->get($this->base.'/invoice/booking/DM-01234')->assertStatus(301)->assertRedirect($this->base.'/bookings/DM-01234');
    $this->get($this->base.'/detail-booking-pay?booking_id=5')->assertStatus(301)->assertRedirect($this->base.'/bookings');
    $this->get($this->base.'/reservasi-checkout')->assertStatus(301)->assertRedirect($this->base.'/rooms');
});
