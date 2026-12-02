<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use App\Http\Api\Mobile\Middleware\Idempotent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Support\MobileAccount;
use Tests\Support\MobileBooking;
use Tests\Support\MobileCatalog;

/*
 * Halaman HTML booking aplikasi (docs/mobile/KONTRAK-API.md §5.4): kembali ke aplikasi setelah membayar, dan halaman
 * bayar tiruan bertanda tangan untuk lokal dan tes.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    Notification::fake();
});

/**
 * Booking aplikasi dengan pembayaran tiruan; mengembalikan alamat halaman bayarnya (payment_url).
 */
function fakePaidMobileBooking(): string
{
    MobileAccount::countries();
    MobileCatalog::seed();
    $member = MobileAccount::member();

    return (string) test()->withToken(MobileAccount::token($member))
        ->postJson(MobileBooking::API.'bookings', MobileBooking::body($member), [Idempotent::HEADER => MobileBooking::KEY])
        ->assertCreated()
        ->json('data.payment_url');
}

it('membuka aplikasi di booking itu setelah membayar, tanpa kunci akses API', function (): void {
    config(['mobile.access_key' => 'kunci-staging']);

    $this->withHeader('Accept-Language', 'id')
        ->get('http://localhost/mobile/return/DM-7K3QXM')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('href="dominic://bookings/DM-7K3QXM"', false)
        ->assertSee('Pembayaran untuk booking DM-7K3QXM sedang diperiksa.');
});

it('memakai bahasa browser dan alamat aplikasi dari config', function (): void {
    config(['mobile.app_booking_url' => 'dominicapp://booking?code={code}']);

    $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
        ->get('http://localhost/mobile/return/DM-7K3QXM')
        ->assertOk()
        ->assertSee('href="dominicapp://booking?code=DM-7K3QXM"', false)
        ->assertSee('Open the app');
});

it('tidak mengenal kode booking dengan tanda baca', function (): void {
    $this->get('http://localhost/mobile/return/DM%3Cscript%3E')->assertNotFound();
});

it('membayar booking aplikasi di halaman tiruan, lalu kembali ke aplikasi', function (): void {
    $url = fakePaidMobileBooking();
    $booking = Booking::query()->latest('id')->firstOrFail();

    expect($url)->toStartWith('https://example.test/mobile/fake-payment/'.$booking->code.'?expires=');

    $page = $this->get(str_replace('https://example.test', 'http://localhost', $url))->assertOk()
        ->assertSee($booking->code)
        ->assertSee('Rp930.000');
    preg_match('/action="([^"]+)"/', (string) $page->getContent(), $form);

    $this->post('http://localhost'.html_entity_decode($form[1]), ['result' => 'paid'])
        ->assertRedirect('/mobile/return/'.$booking->code);

    expect($booking->refresh()->status)->toBe(BookingStatus::Paid)
        ->and(Payment::query()->where('booking_id', $booking->id)->sole()->method)->toBe('fake');
});

it('bisa menggagalkan pembayaran tiruan', function (): void {
    $url = fakePaidMobileBooking();
    $booking = Booking::query()->latest('id')->firstOrFail();
    $action = URL::temporarySignedRoute('mobile.payments.fake.store', now()->addMinutes(30), ['invoice' => $booking->code], absolute: false);

    $this->post('http://localhost'.$action, ['result' => 'failed'])->assertRedirect('/mobile/return/'.$booking->code);

    expect($booking->refresh()->status)->toBe(BookingStatus::Failed)
        ->and($url)->not->toBe('');
});

it('menolak halaman tiruan tanpa tanda tangan, di produksi, dan untuk pembayaran yang bukan tiruan', function (): void {
    fakePaidMobileBooking();
    $booking = Booking::query()->latest('id')->firstOrFail();
    $signed = fn (): string => 'http://localhost'.URL::temporarySignedRoute('mobile.payments.fake.show', now()->addMinutes(30), ['invoice' => $booking->code], absolute: false);

    $this->get('http://localhost/mobile/fake-payment/'.$booking->code)->assertForbidden();

    config(['payment.gateway' => 'doku']);
    $this->get($signed())->assertNotFound();

    config(['payment.gateway' => 'fake']);
    Payment::query()->where('booking_id', $booking->id)->update(['gateway' => GatewayCode::Doku]);
    $this->get($signed())->assertNotFound();

    expect(Payment::query()->where('booking_id', $booking->id)->sole()->status)->toBe(PaymentStatus::Pending);
});

it('tidak menyediakan halaman tiruan untuk booking situs', function (): void {
    MobileAccount::countries();
    MobileCatalog::seed();
    $web = bookNights(Room::query()->findOrFail(11), ['2026-12-20'], 1, BookingStatus::Pending);
    Payment::query()->create(['booking_id' => $web->id, 'gateway' => GatewayCode::Fake, 'invoice_number' => $web->code, 'amount' => 450_000, 'status' => PaymentStatus::Pending]);

    $this->get('http://localhost'.URL::temporarySignedRoute('mobile.payments.fake.show', now()->addMinutes(30), ['invoice' => $web->code], absolute: false))
        ->assertNotFound();
});
