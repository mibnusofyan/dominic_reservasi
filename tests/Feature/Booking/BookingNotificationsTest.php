<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\PickupPoint;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Booking\Quoter;
use App\Domain\Booking\SettleBooking;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Payment\Payment;
use App\Notifications\BookingConfirmed;
use App\Notifications\BookingExpired;
use App\Notifications\BookingPaidForHotel;
use App\Notifications\BookingPlaced;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\SentMessage;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'name' => 'Hotel Satu', 'code' => 'DM', 'offers_pickup' => true, 'email' => 'info@hotel.test', 'reservation_email' => 'reservasi@hotel.test',
    ]);
    $this->checkIn = CarbonImmutable::today()->addDays(10);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);
    ratesFrom($this->room, $this->checkIn, [300_000, 350_000]);
    $this->member = Member::factory()->create(['email' => 'tamu@example.test']);
    // Alamat situs hotel di email memakai skema dan port request yang sedang berjalan, seperti di situs hotel.
    $this->app->instance('request', Request::create('http://satu.dominicgroups.test/'));
    $this->status = fn (Booking $booking): string => 'http://satu.dominicgroups.test/bookings/'.$booking->code;
});

/**
 * Booking dua malam lewat alur checkout yang sebenarnya, dalam bahasa situs tertentu.
 */
function placeFor(object $test, ?string $locale = null, ?CarbonImmutable $checkIn = null): Payment
{
    if ($locale !== null) {
        app()->setLocale($locale);
    }
    $stay = new Stay($checkIn ?? $test->checkIn, 2, 1, 2);

    return app(PlaceBooking::class)->place($test->member, new BookingRequest(
        hotel: $test->hotel, room: $test->room, stay: $stay, extrabeds: 0, pickupPoint: PickupPoint::Station,
        specialRequest: 'Tiba malam', guestName: 'Siti Aminah', guestPhone: '0812 3456 7890',
        expectedAmount: app(Quoter::class)->quote($test->room, $stay, 0, $test->member)->amountDue(),
    ));
}

it('mengirim email booking dibuat ke tamu, dalam bahasa saat memesan, dengan tautan ke halaman booking', function (): void {
    Notification::fake();
    placeFor($this, 'en');
    $booking = Booking::query()->sole();

    expect($booking->locale)->toBe('en');
    Notification::assertSentTo($this->member, BookingPlaced::class, fn (BookingPlaced $notification): bool => $notification->locale === 'en'
        && $notification->url === ($this->status)($booking));

    app()->setLocale('id');
    $mail = (new BookingPlaced($booking, ($this->status)($booking)))->toMail($this->member);
    expect($mail->subject)->toBe('Selesaikan pembayaran booking '.$booking->code)
        ->and($mail->actionText)->toBe('Bayar sekarang')
        ->and($mail->actionUrl)->toBe(($this->status)($booking))
        ->and((string) $mail->render())->toContain('Kode booking: '.$booking->code)
        ->toContain('Hotel: Hotel Satu')
        ->toContain('Kamar: Deluxe Twin × 1')
        ->toContain('Tamu: 2 tamu')
        ->toContain('Total bayar: Rp650.000')
        ->toContain('Bayar sebelum '.$booking->expires_at?->translatedFormat('j F Y, H:i'));
});

it('mengirim konfirmasi lunas dengan tautan invoice ke tamu dan rincian booking ke alamat reservasi hotel', function (): void {
    Notification::fake();
    $payment = placeFor($this);
    $booking = Booking::query()->sole();

    // Nominal yang berbeda tidak melunasi booking, jadi tidak ada email.
    expect(app(SettleBooking::class)->paid($payment, 649_999))->toBeFalse();
    Notification::assertNotSentTo($this->member, BookingConfirmed::class);
    Notification::assertSentOnDemandTimes(BookingPaidForHotel::class, 0);

    expect(app(SettleBooking::class)->paid($payment, 650_000))->toBeTrue();

    Notification::assertSentTo($this->member, BookingConfirmed::class, fn (BookingConfirmed $notification): bool => $notification->locale === 'id'
        && str_starts_with($notification->invoiceUrl, 'http://satu.dominicgroups.test/invoices/'.$booking->code.'?signature=')
        && $notification->bookingUrl === ($this->status)($booking));
    Notification::assertSentOnDemand(BookingPaidForHotel::class, fn (BookingPaidForHotel $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'reservasi@hotel.test'
        && $notification->locale === 'id');

    $hotelMail = (new BookingPaidForHotel($booking->refresh()))->toMail(new AnonymousNotifiable);
    expect($hotelMail->subject)->toBe('Booking lunas '.$booking->code.', Siti Aminah')
        ->and((string) $hotelMail->render())->toContain('Nama tamu: Siti Aminah')
        ->toContain('Kontak: tamu@example.test, 0812 3456 7890')
        ->toContain('Lama menginap: 2 malam')
        ->toContain('Penjemputan: Stasiun kereta')
        ->toContain('Permintaan khusus: Tiba malam');
});

it('mengirim rincian satu email per alamat staf yang sah, dan tidak mengirim bila hotel tidak punya alamat', function (): void {
    Notification::fake();
    // Seperti data situs lama: beberapa alamat dipisah koma, ada yang tidak sah.
    $this->hotel->update(['reservation_email' => 'reservasi@hotel.test,manajer@hotel.test,bukan-email']);
    $payment = placeFor($this);
    app(SettleBooking::class)->paid($payment, $payment->amount);

    Notification::assertSentOnDemandTimes(BookingPaidForHotel::class, 2);
    foreach (['reservasi@hotel.test', 'manajer@hotel.test'] as $address) {
        Notification::assertSentOnDemand(BookingPaidForHotel::class, fn (BookingPaidForHotel $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === $address);
    }

    Notification::fake();
    $this->hotel->update(['reservation_email' => null, 'email' => null]);
    $later = $this->checkIn->addDays(5);
    ratesFrom($this->room, $later, [300_000, 300_000]);
    $second = placeFor($this, checkIn: $later);
    app(SettleBooking::class)->paid($second, $second->amount);

    Notification::assertSentOnDemandTimes(BookingPaidForHotel::class, 0);
    Notification::assertSentTo($this->member, BookingConfirmed::class);
});

it('mengirim email kedaluwarsa satu kali, dengan tautan untuk mencari kamar yang sama lagi', function (): void {
    Notification::fake();
    placeFor($this, 'en');
    $booking = Booking::query()->sole();

    $this->travel(31)->minutes();
    $this->artisan('bookings:expire')->assertSuccessful();

    Notification::assertSentTo($this->member, BookingExpired::class, fn (BookingExpired $notification): bool => $notification->locale === 'en'
        && $notification->searchUrl === 'http://satu.dominicgroups.test/rooms?check_in='.$this->checkIn->toDateString().'&nights=2&guests=2&rooms=1');

    app()->setLocale('en');
    $mail = (new BookingExpired($booking->refresh(), 'http://satu.dominicgroups.test/rooms'))->toMail($this->member);
    expect($mail->subject)->toBe('Booking '.$booking->code.' cancelled')
        ->and($mail->actionText)->toBe('Search rooms again');

    // Penjadwal berjalan setiap menit; booking yang sudah kedaluwarsa tidak dikirimi email lagi.
    Notification::fake();
    $this->artisan('bookings:expire')->expectsOutputToContain('Booking kedaluwarsa: 0')->assertSuccessful();
    Notification::assertNothingSent();
});

it('mengirim email lewat antrean: ke tamu dalam bahasa saat memesan, ke staf hotel dalam bahasa Indonesia', function (): void {
    $this->hotel->update(['reservation_email' => 'reservasi@hotel.test,manajer@hotel.test']);
    $payment = placeFor($this, 'en');
    // Pembayaran bisa dikonfirmasi dari request lain yang bahasanya berbeda.
    app()->setLocale('id');
    app(SettleBooking::class)->paid($payment, $payment->amount);
    $code = $payment->booking->code;

    $messages = app('mailer')->getSymfonyTransport()->messages();
    $sent = $messages->map(fn (SentMessage $message): array => [
        $message->getEnvelope()->getRecipients()[0]->getAddress(),
        $message->getOriginalMessage()->getSubject(),
    ]);

    expect($sent->all())->toBe([
        ['tamu@example.test', 'Complete the payment for booking '.$code],
        ['tamu@example.test', 'Payment for booking '.$code.' received'],
        ['reservasi@hotel.test', 'Booking lunas '.$code.', Siti Aminah'],
        ['manajer@hotel.test', 'Booking lunas '.$code.', Siti Aminah'],
    ]);
    expect($messages[1]->getOriginalMessage()->getHtmlBody())
        ->toContain('Download invoice')
        ->toContain('http://satu.dominicgroups.test/invoices/'.$code.'?signature=');
});
