<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingHistory;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Booking\Quoter;
use App\Domain\Booking\SettleBooking;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Payment\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['code' => 'DM']);
    $this->checkIn = CarbonImmutable::today()->addDays(10);
    $this->room = roomFor($this->hotel);
    ratesFrom($this->room, $this->checkIn, [300_000, 350_000]);
    $this->member = Member::factory()->create();
    $this->app->instance('request', Request::create('http://satu.dominicgroups.test/'));
});

function placeLogged(object $test): Payment
{
    $stay = new Stay($test->checkIn, 2, 1, 2);

    return app(PlaceBooking::class)->place($test->member, new BookingRequest(
        hotel: $test->hotel, room: $test->room, stay: $stay, extrabeds: 0, pickupPoint: null, specialRequest: null,
        guestName: 'Siti Aminah', guestPhone: '0812 3456 7890',
        expectedAmount: app(Quoter::class)->quote($test->room, $stay, 0, $test->member)->amountDue(),
    ));
}

/**
 * Ringkasan riwayat status: peristiwa, jenis pelaku, dan keterangannya.
 *
 * @return list<array{string, string, array<string, mixed>}>
 */
function logEntries(Booking $booking): array
{
    return app(BookingHistory::class)->of($booking)->map(fn ($entry): array => [
        (string) $entry->event,
        $entry->causer === null ? 'sistem' : class_basename($entry->causer),
        $entry->properties?->toArray() ?? [],
    ])->all();
}

it('mencatat booking dibuat oleh member lalu lunas oleh sistem, sekali saja', function (): void {
    $payment = placeLogged($this);
    $booking = Booking::query()->sole();

    // Pelunasan dari halaman bayar terjadi saat tamu sedang masuk, tetapi yang mengonfirmasinya penyedia pembayaran.
    $this->actingAs($this->member, 'member');
    Auth::shouldUse('member');
    expect(app(SettleBooking::class)->paid($payment, 650_000, 'VIRTUAL_ACCOUNT_BCA'))->toBeTrue()
        ->and(app(SettleBooking::class)->paid($payment, 650_000))->toBeFalse();

    // Hotelnya ikut dicatat untuk saringan hotel di log aktivitas.
    expect(logEntries($booking))->toBe([
        ['created', 'Member', ['invoice_number' => $booking->code, 'amount' => 650_000, 'hotel_id' => $this->hotel->id]],
        ['paid', 'sistem', ['invoice_number' => $booking->code, 'amount' => 650_000, 'method' => 'VIRTUAL_ACCOUNT_BCA', 'hotel_id' => $this->hotel->id]],
    ]);
});

it('mencatat tagihan gagal dan kedaluwarsa oleh sistem', function (): void {
    $failed = placeLogged($this);
    app(SettleBooking::class)->failed($failed);
    app(SettleBooking::class)->failed($failed);

    expect(array_column(logEntries($failed->booking), 0))->toBe(['created', 'failed'])
        ->and(logEntries($failed->booking)[1][1])->toBe('sistem');

    $expiring = placeLogged($this);
    $this->travel(31)->minutes();
    $this->artisan('bookings:expire')->assertSuccessful();
    $this->artisan('bookings:expire')->assertSuccessful();

    expect(logEntries($expiring->booking))->toBe([
        ['created', 'Member', ['invoice_number' => $expiring->booking->code, 'amount' => 650_000, 'hotel_id' => $this->hotel->id]],
        ['expired', 'sistem', ['hotel_id' => $this->hotel->id]],
    ]);
});
