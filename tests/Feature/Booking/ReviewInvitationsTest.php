<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Notifications\ReviewInvitation;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);
    $this->member = Member::factory()->create(['email' => 'tamu@example.test']);
    // Alamat situs hotel di email memakai skema dan port request yang sedang berjalan, seperti di situs hotel.
    $this->app->instance('request', Request::create('http://satu.dominicgroups.test/'));
});

/**
 * Booking satu malam yang tanggal check-out-nya sekian hari lalu.
 */
function checkedOut(object $test, int $daysAgo, BookingStatus $status = BookingStatus::Paid, ?Member $member = null): Booking
{
    return bookNights($test->room, [today()->subDays($daysAgo + 1)->toDateString()], 1, $status, member: $member ?? $test->member);
}

it('mengundang booking lunas sehari sampai tujuh hari setelah check-out, satu kali per booking', function (): void {
    Notification::fake();
    $yesterday = checkedOut($this, 1);
    $weekAgo = checkedOut($this, 7);
    $today = checkedOut($this, 0);
    // Booking lama hasil impor yang check-out-nya sudah lama tidak ikut diundang.
    $tooOld = checkedOut($this, 8);
    $pending = checkedOut($this, 2, BookingStatus::Pending);
    $expired = checkedOut($this, 2, BookingStatus::Expired);
    $reviewed = checkedOut($this, 4);
    Review::query()->create(['booking_id' => $reviewed->id, 'member_id' => $this->member->id, 'hotel_id' => $this->hotel->id, 'rating' => 5, 'status' => ReviewStatus::Pending]);
    $leaver = Member::factory()->create();
    $deleted = checkedOut($this, 5, member: $leaver);
    $leaver->delete();
    $invalidEmail = checkedOut($this, 6, member: Member::factory()->create(['email' => 'bukan-email']));

    $this->artisan('reviews:invite')->expectsOutputToContain('Undangan ulasan terkirim: 2')->assertSuccessful();

    Notification::assertSentTimes(ReviewInvitation::class, 2);
    foreach ([$yesterday, $weekAgo] as $booking) {
        Notification::assertSentTo($this->member, ReviewInvitation::class, fn (ReviewInvitation $notification): bool => $notification->booking->is($booking));
        expect($booking->refresh()->review_invited_at)->not->toBeNull();
    }
    foreach ([$today, $tooOld, $pending, $expired, $reviewed, $deleted, $invalidEmail] as $booking) {
        expect($booking->refresh()->review_invited_at)->toBeNull();
    }

    // Penjadwal berjalan setiap hari; booking yang sudah diundang tidak diundang lagi.
    Notification::fake();
    $this->artisan('reviews:invite')->expectsOutputToContain('Undangan ulasan terkirim: 0')->assertSuccessful();
    Notification::assertNothingSent();
});

it('mengundang dalam bahasa saat memesan, dengan tautan bertanda tangan ke formulir di situs hotel', function (): void {
    Notification::fake();
    $english = checkedOut($this, 1);
    $english->update(['locale' => 'en']);
    // Booking lama hasil impor tidak menyimpan bahasa.
    $imported = checkedOut($this, 2);

    $this->artisan('reviews:invite')->assertSuccessful();

    Notification::assertSentTo($this->member, ReviewInvitation::class, fn (ReviewInvitation $notification): bool => $notification->booking->is($english)
        && $notification->locale === 'en'
        && str_starts_with($notification->url, 'http://satu.dominicgroups.test/reviews/'.$english->code.'?signature='));
    Notification::assertSentTo($this->member, ReviewInvitation::class, fn (ReviewInvitation $notification): bool => $notification->booking->is($imported)
        && $notification->locale === 'id');

    app()->setLocale('en');
    $mail = (new ReviewInvitation($english->refresh(), 'http://satu.dominicgroups.test/reviews/'.$english->code))->toMail($this->member);
    expect($mail->subject)->toBe('How was your stay at Hotel Satu?')
        ->and($mail->actionText)->toBe('Write a review')
        ->and((string) $mail->render())->toContain('Booking code: '.$english->code)
        ->toContain('just give a rating from 1 to 5');
});

it('mengirim undangan lewat antrean dan pengirim email yang sebenarnya', function (): void {
    $booking = checkedOut($this, 1);

    $this->artisan('reviews:invite')->assertSuccessful();

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);
    $email = $messages->first()->getOriginalMessage();
    expect($email->getTo()[0]->getAddress())->toBe('tamu@example.test')
        ->and($email->getSubject())->toBe('Bagaimana menginap Anda di Hotel Satu?')
        ->and($email->getHtmlBody())->toContain('Tulis ulasan')
        ->toContain('http://satu.dominicgroups.test/reviews/'.$booking->code.'?signature=');
});

it('menjadwalkan undangan ulasan setiap hari pukul 10.00', function (): void {
    $this->artisan('schedule:list')->expectsOutputToContain('reviews:invite');

    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'reviews:invite'));

    expect($event)->not->toBeNull()
        ->and($event?->expression)->toBe('0 10 * * *');
});
