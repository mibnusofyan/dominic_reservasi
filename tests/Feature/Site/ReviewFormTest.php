<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);
    $this->member = Member::factory()->create();
    $this->base = 'http://satu.dominicgroups.test';
});

/**
 * Booking dua malam yang tanggal check-out-nya sekian hari lalu; angka negatif berarti check-out masih akan datang.
 */
function stayFor(object $test, int $checkOutDaysAgo = 1, BookingStatus $status = BookingStatus::Paid): Booking
{
    $checkOut = today()->subDays($checkOutDaysAgo);

    return bookNights($test->room, [$checkOut->copy()->subDays(2)->toDateString(), $checkOut->copy()->subDay()->toDateString()], 1, $status, member: $test->member);
}

function reviewPath(Booking $booking): string
{
    return URL::signedRoute('reviews.create', ['code' => $booking->code], absolute: false);
}

it('membuka formulir ulasan dari tautan undangan tanpa perlu masuk', function (): void {
    $booking = stayFor($this);

    $this->get($this->base.reviewPath($booking))
        ->assertOk()
        ->assertSee('<title>Tulis ulasan', false)
        ->assertSeeInOrder(['Hotel Satu', 'Deluxe Twin × 1', $booking->code, 'Penilaian Anda', 'Buruk', 'Kurang', 'Cukup', 'Baik', 'Sangat baik',
            'Ceritakan pengalaman Anda', 'Ulasan tampil di situs hotel bersama nama depan Anda setelah diperiksa staf hotel.', 'Kirim ulasan'])
        ->assertSee('name="rating" value="5"', false)
        ->assertSee('action="'.e($this->base.reviewPath($booking)).'"', false);
    $this->assertGuest('member');
});

it('menyimpan ulasan yang menunggu moderasi, satu per booking', function (): void {
    $booking = stayFor($this);
    $url = $this->base.reviewPath($booking);

    $this->followingRedirects()->post($url, ['rating' => '4', 'comment' => '  Kamar bersih dan sarapannya enak.  '])
        ->assertOk()
        ->assertSee('Terima kasih, ulasan Anda sudah kami terima.')
        ->assertSee('Ulasan untuk booking ini sudah kami terima.')
        ->assertDontSee('Kirim ulasan');

    $review = Review::query()->sole();
    expect($review->booking_id)->toBe($booking->id)
        ->and($review->member_id)->toBe($this->member->id)
        ->and($review->hotel_id)->toBe($this->hotel->id)
        ->and($review->rating)->toBe(4)
        ->and($review->comment)->toBe('Kamar bersih dan sarapannya enak.')
        ->and($review->status)->toBe(ReviewStatus::Pending)
        ->and($review->published_at)->toBeNull();

    // Kiriman kedua, misalnya tombol yang ditekan dua kali, tidak mengubah ulasan pertama.
    $this->post($url, ['rating' => '1'])->assertRedirect($url);
    expect(Review::query()->sole()->rating)->toBe(4);
});

it('menyimpan ulasan tanpa komentar', function (): void {
    $booking = stayFor($this);

    $this->post($this->base.reviewPath($booking), ['rating' => '5', 'comment' => ''])->assertRedirect();

    expect(Review::query()->sole()->comment)->toBeNull();
});

it('memeriksa penilaian dan panjang komentar', function (): void {
    $url = $this->base.reviewPath(stayFor($this));

    $this->post($url, ['comment' => 'Tanpa nilai'])->assertSessionHasErrors(['rating' => 'Penilaian wajib diisi.']);
    $this->post($url, ['rating' => '6'])->assertSessionHasErrors(['rating' => 'Penilaian harus antara 1 dan 5.']);
    $this->post($url, ['rating' => '5', 'comment' => str_repeat('a', 2001)])->assertSessionHasErrors(['comment' => 'Komentar paling banyak 2000 karakter.']);

    expect(Review::query()->count())->toBe(0);
});

it('menolak tautan ulasan tanpa tanda tangan atau yang diubah', function (): void {
    $booking = stayFor($this);
    $other = stayFor($this, 3);

    $this->get($this->base.'/reviews/'.$booking->code)->assertForbidden();
    $this->get($this->base.reviewPath($booking).'0')->assertForbidden();
    // Tanda tangan sebuah booking tidak membuka formulir booking lain.
    $this->get($this->base.'/reviews/'.$other->code.'?signature='.str(reviewPath($booking))->after('signature='))->assertForbidden();
    $this->post($this->base.'/reviews/'.$booking->code, ['rating' => '5'])->assertForbidden();

    expect(Review::query()->count())->toBe(0);
});

it('hanya menerima ulasan untuk booking lunas yang check-out-nya sudah lewat, di situs hotel booking itu', function (): void {
    $booking = stayFor($this);
    $pending = stayFor($this, 1, BookingStatus::Pending);
    $checkingOutToday = stayFor($this, 0);
    $upcoming = stayFor($this, -3);
    Hotel::factory()->withDomain('dua.dominicgroups.test')->create(['code' => 'DUA']);

    foreach ([$pending, $checkingOutToday, $upcoming] as $notYet) {
        $this->get($this->base.reviewPath($notYet))->assertNotFound();
        $this->post($this->base.reviewPath($notYet), ['rating' => '5'])->assertNotFound();
    }
    $this->get('http://dua.dominicgroups.test'.reviewPath($booking))->assertNotFound();
    $this->get('http://dominicgroups.test'.reviewPath($booking))->assertNotFound();

    expect(Review::query()->count())->toBe(0);
});

it('menautkan formulir ulasan dari halaman booking pemiliknya setelah menginap', function (): void {
    $booking = stayFor($this);
    $upcoming = stayFor($this, -3);

    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$booking->code)
        ->assertOk()
        ->assertSee('Pembayaran sudah kami terima. Terima kasih telah menginap.')
        ->assertSeeInOrder(['Ulasan', 'Bagaimana menginap Anda?', 'Tulis ulasan'])
        ->assertSee('href="'.$this->base.'/reviews/'.$booking->code.'?signature=', false);

    Review::query()->create(['booking_id' => $booking->id, 'member_id' => $this->member->id, 'hotel_id' => $this->hotel->id, 'rating' => 5, 'status' => ReviewStatus::Pending]);
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$booking->code)
        ->assertSee('Ulasan untuk booking ini sudah kami terima.')
        ->assertDontSee('/reviews/', false);

    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$upcoming->code)
        ->assertSee('Pembayaran sudah kami terima. Sampai jumpa di hotel.')
        ->assertDontSee('Tulis ulasan');
});
