<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Member\Member;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\MobileAccount;
use Tests\Support\MobileBooking;
use Tests\Support\MobileCatalog;

/*
 * Ulasan dari riwayat booking (docs/mobile/KONTRAK-API.md §6, keputusan M-12), dengan alur formulir ulasan situs: hanya
 * booking lunas yang tanggal check-out-nya sudah lewat, satu ulasan per booking, dan ulasan menunggu moderasi staf sebelum
 * tampil. Kasus black-box Inkremen 4 (rencana §5): penilaian 0, 1, 5, dan 6; komentar melebihi batas; booking yang belum
 * check-out; dan ulasan kedua untuk booking yang sama.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    Notification::fake();
    MobileAccount::countries();
    MobileCatalog::seed();
    $this->member = MobileAccount::member();
    $this->withToken(MobileAccount::token($this->member))->withHeader('Accept-Language', 'id');
});

/**
 * Booking satu malam di kamar 11 (hotel 1) dengan tanggal check-out itu; bawaannya milik member contoh, lunas, dan
 * check-out kemarin, jadi bisa diulas.
 */
function stayedBooking(string $checkOut = '2026-11-29', BookingStatus $status = BookingStatus::Paid, ?Member $member = null): Booking
{
    $night = CarbonImmutable::parse($checkOut)->subDay()->toDateString();

    return bookNights(Room::query()->findOrFail(11), [$night], 1, $status, member: $member ?? Member::query()->findOrFail(MobileAccount::MEMBER_ID));
}

/**
 * @param  array<string, mixed>  $body
 */
function postBookingReview(string $code, array $body): TestResponse
{
    return test()->postJson(MobileBooking::API.'me/bookings/'.$code.'/review', $body);
}

/**
 * Ulasan yang ditulis selama tes, tanpa ulasan contoh katalog (MobileCatalog, id 1001).
 *
 * @return Builder<Review>
 */
function sentReviews(): Builder
{
    return Review::query()->whereKeyNot(1001);
}

it('menerima ulasan booking lunas yang check-out-nya sudah lewat, menunggu moderasi staf', function (): void {
    $booking = stayedBooking();

    $response = postBookingReview($booking->code, ['rating' => 4, 'comment' => 'Kamar bersih, staf ramah.'])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private');

    $review = sentReviews()->sole();

    expect($response->json('data'))->toBe([
        'id' => $review->id,
        'reviewer_name' => 'Rina W.',
        'rating' => 4,
        'comment' => 'Kamar bersih, staf ramah.',
        'stay_month' => '2026-11',
        'reply' => null,
        'replied_at' => null,
        'status' => 'pending',
        'created_at' => '2026-11-30T09:00:00+07:00',
    ])
        ->and($response->json('meta'))->toBe([])
        ->and([$review->booking_id, $review->member_id, $review->hotel_id])->toBe([$booking->id, MobileAccount::MEMBER_ID, 1])
        ->and($review->status)->toBe(ReviewStatus::Pending)
        ->and($review->published_at)->toBeNull();
});

it('menerima penilaian 1 sampai 5 dan menolak di luarnya', function (int $rating, int $status): void {
    $booking = stayedBooking();

    $response = postBookingReview($booking->code, ['rating' => $rating])->assertStatus($status);

    if ($status === 201) {
        $response->assertJsonPath('data.rating', $rating)->assertJsonPath('data.comment', null);
        expect(sentReviews()->sole()->rating)->toBe($rating);

        return;
    }

    $response->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonPath('error.fields.rating', ['Penilaian harus antara 1 dan 5.']);
    expect(sentReviews()->count())->toBe(0);
})->with([
    'rating 0' => [0, 422],
    'rating 1' => [1, 201],
    'rating 5' => [5, 201],
    'rating 6' => [6, 422],
]);

it('menolak penilaian yang kosong atau bukan bilangan bulat', function (mixed $rating, string $message): void {
    $booking = stayedBooking();

    postBookingReview($booking->code, ['rating' => $rating, 'comment' => 'Bagus.'])
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.rating.0', $message);
})->with([
    'tanpa penilaian' => [null, 'Penilaian wajib diisi.'],
    'pecahan' => [4.5, 'Penilaian harus berupa bilangan bulat.'],
    'teks' => ['lima', 'Penilaian harus berupa bilangan bulat.'],
]);

it('menerima komentar sampai 2.000 karakter dan menolak yang lebih panjang', function (string $letter, int $length, int $status): void {
    $booking = stayedBooking();
    $comment = str_repeat($letter, $length);

    $response = postBookingReview($booking->code, ['rating' => 5, 'comment' => $comment])->assertStatus($status);

    if ($status === 201) {
        expect($response->json('data.comment'))->toBe($comment)
            ->and(sentReviews()->sole()->comment)->toBe($comment);

        return;
    }

    $response->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonPath('error.fields.comment', ['Komentar paling banyak 2000 karakter.']);
    expect(sentReviews()->count())->toBe(0);
})->with([
    '2.000 karakter' => ['a', 2000, 201],
    '2.001 karakter' => ['a', 2001, 422],
    // Batasnya dihitung per huruf, seperti formulir situs, bukan per byte.
    '2.000 huruf beraksen' => ['é', 2000, 201],
]);

it('menyimpan komentar kosong sebagai tanpa komentar dan membuang spasi di tepinya, seperti situs', function (): void {
    $blank = stayedBooking();
    $padded = stayedBooking('2026-11-20');

    postBookingReview($blank->code, ['rating' => 3, 'comment' => '   '])->assertCreated()->assertJsonPath('data.comment', null);
    postBookingReview($padded->code, ['rating' => 3, 'comment' => "  Sarapan enak.\n  "])->assertCreated()
        ->assertJsonPath('data.comment', 'Sarapan enak.');

    expect(sentReviews()->orderBy('id')->pluck('comment')->all())->toBe([null, 'Sarapan enak.']);
});

it('menolak ulasan untuk booking yang belum selesai menginap atau tidak lunas', function (string $checkOut, BookingStatus $status): void {
    $booking = stayedBooking($checkOut, $status);

    postBookingReview($booking->code, ['rating' => 5, 'comment' => 'Bagus.'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'REVIEW_NOT_ALLOWED')
        ->assertJsonPath('error.message', 'Ulasan bisa ditulis setelah menginap, untuk booking yang sudah lunas.');

    expect(sentReviews()->count())->toBe(0);
})->with([
    'lunas, check-out hari ini' => ['2026-11-30', BookingStatus::Paid],
    'lunas, belum menginap' => ['2026-12-06', BookingStatus::Paid],
    'menunggu pembayaran' => ['2026-11-29', BookingStatus::Pending],
    'kedaluwarsa' => ['2026-11-29', BookingStatus::Expired],
    'gagal' => ['2026-11-29', BookingStatus::Failed],
    'dibatalkan staf' => ['2026-11-29', BookingStatus::Cancelled],
]);

it('menolak ulasan kedua untuk booking yang sama tanpa mengubah ulasan pertama', function (): void {
    $booking = stayedBooking();
    postBookingReview($booking->code, ['rating' => 5, 'comment' => 'Ulasan pertama.'])->assertCreated();

    postBookingReview($booking->code, ['rating' => 1, 'comment' => 'Ulasan kedua.'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'REVIEW_ALREADY_SUBMITTED')
        ->assertJsonPath('error.message', 'Ulasan untuk booking ini sudah kami terima.');

    $review = sentReviews()->sole();
    expect([$review->rating, $review->comment])->toBe([5, 'Ulasan pertama.']);
});

it('menolak kiriman yang bersamaan untuk booking yang sama lewat indeks unik ulasan', function (): void {
    $booking = stayedBooking();

    // Kiriman lain untuk booking ini tersimpan tepat setelah pemeriksaan kiriman ini lewat, misalnya tombol yang ditekan
    // dua kali.
    Review::creating(static function () use ($booking): void {
        DB::table('reviews')->insert([
            'booking_id' => $booking->id,
            'member_id' => $booking->member_id,
            'hotel_id' => $booking->hotel_id,
            'rating' => 5,
            'comment' => 'Kiriman pertama.',
            'status' => ReviewStatus::Pending->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    postBookingReview($booking->code, ['rating' => 2, 'comment' => 'Kiriman kedua.'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'REVIEW_ALREADY_SUBMITTED');

    expect(sentReviews()->sole()->comment)->toBe('Kiriman pertama.');
});

it('tidak menerima ulasan untuk booking member lain atau kode yang tidak ada', function (): void {
    $other = stayedBooking(member: Member::factory()->create());

    postBookingReview($other->code, ['rating' => 5])->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    postBookingReview('DM-TIDAKADA', ['rating' => 5])->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');

    expect(sentReviews()->count())->toBe(0);
});

it('butuh token member', function (): void {
    $booking = stayedBooking();

    $this->flushHeaders()->withHeader('Accept-Language', 'id')
        ->postJson(MobileBooking::API.'me/bookings/'.$booking->code.'/review', ['rating' => 5])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED')
        ->assertHeader('Cache-Control', 'no-store, private');

    expect(sentReviews()->count())->toBe(0);
});

it('menjawab galat ulasan dalam bahasa permintaan', function (): void {
    $booking = stayedBooking('2026-12-06');

    $this->withHeader('Accept-Language', 'en')
        ->postJson(MobileBooking::API.'me/bookings/'.$booking->code.'/review', ['rating' => 5])
        ->assertConflict()
        ->assertJsonPath('error.message', 'You can write a review after your stay, for a paid booking.');

    $this->withHeader('Accept-Language', 'en')
        ->postJson(MobileBooking::API.'me/bookings/'.stayedBooking()->code.'/review', ['rating' => 9])
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.rating', ['The rating field must be between 1 and 5.']);
});

describe('detail booking', function (): void {
    it('menawarkan ulasan hanya untuk booking lunas yang check-out-nya sudah lewat', function (string $checkOut, BookingStatus $status, bool $reviewable): void {
        $booking = stayedBooking($checkOut, $status);

        $this->getJson(MobileBooking::API.'me/bookings/'.$booking->code)->assertOk()
            ->assertJsonPath('data.reviewable', $reviewable)
            ->assertJsonPath('data.review', null);
    })->with([
        'lunas, check-out kemarin' => ['2026-11-29', BookingStatus::Paid, true],
        'lunas, check-out hari ini' => ['2026-11-30', BookingStatus::Paid, false],
        'lunas, belum menginap' => ['2026-12-06', BookingStatus::Paid, false],
        'dibatalkan staf' => ['2026-11-29', BookingStatus::Cancelled, false],
        'kedaluwarsa' => ['2026-11-29', BookingStatus::Expired, false],
    ]);

    it('menampilkan ulasan member dan statusnya setelah dikirim', function (): void {
        $booking = stayedBooking();
        $id = (int) postBookingReview($booking->code, ['rating' => 4, 'comment' => 'Nyaman.'])->assertCreated()->json('data.id');

        $response = $this->getJson(MobileBooking::API.'me/bookings/'.$booking->code)->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.reviewable', false);

        expect($response->json('data.review'))->toBe([
            'id' => $id,
            'reviewer_name' => 'Rina W.',
            'rating' => 4,
            'comment' => 'Nyaman.',
            'stay_month' => '2026-11',
            'reply' => null,
            'replied_at' => null,
            'status' => 'pending',
            'created_at' => '2026-11-30T09:00:00+07:00',
        ]);
    });

    it('ikut menampilkan ulasan yang disembunyikan staf, dengan statusnya', function (): void {
        $booking = stayedBooking();
        postBookingReview($booking->code, ['rating' => 1])->assertCreated();
        sentReviews()->update(['status' => ReviewStatus::Hidden]);

        $this->getJson(MobileBooking::API.'me/bookings/'.$booking->code)->assertOk()
            ->assertJsonPath('data.reviewable', false)
            ->assertJsonPath('data.review.status', 'hidden');
    });
});

it('masuk moderasi panel admin, lalu tampil di aplikasi dan situs setelah diterbitkan dan dibalas', function (): void {
    $booking = stayedBooking();
    $id = (int) postBookingReview($booking->code, ['rating' => 5, 'comment' => 'Ulasan dari aplikasi.'])->assertCreated()->json('data.id');
    $published = fn (): array => array_column($this->getJson(MobileBooking::API.'hotels/1/reviews')->assertOk()->json('data'), 'comment');

    // Belum tampil di aplikasi maupun situs sebelum dimoderasi.
    expect($published())->not->toContain('Ulasan dari aplikasi.');
    $this->get('http://dominic.example.test/')->assertOk()->assertDontSee('Ulasan dari aplikasi.');

    // Staf hotel yang berhak memoderasi ulasan, seperti tes panel admin.
    config(['tenancy.landing_hosts' => ['localhost']]);
    Permission::findOrCreate('reviews.manage', 'staff');
    Role::findOrCreate('staf-ulasan', 'staff')->syncPermissions(['reviews.manage']);
    $staff = Staff::factory()->create();
    $staff->assignRole('staf-ulasan');
    $staff->hotels()->attach(1);

    $this->actingAs($staff, 'staff')->get('http://localhost/admin/reviews?status=pending')->assertOk()
        ->assertSee('Ulasan dari aplikasi.')
        ->assertSee($booking->code);

    $this->travel(1)->day();
    $this->post('http://localhost/admin/reviews/'.$id.'/publish')->assertRedirect();
    $this->put('http://localhost/admin/reviews/'.$id.'/reply', ['reply' => 'Terima kasih, Kak Rina.'])->assertRedirect();

    // Tampil di daftar ulasan hotel aplikasi dan beranda situs, bersama balasan hotel.
    expect($this->getJson(MobileBooking::API.'hotels/1/reviews')->assertOk()->json('data.0'))->toBe([
        'id' => $id,
        'reviewer_name' => 'Rina W.',
        'rating' => 5,
        'comment' => 'Ulasan dari aplikasi.',
        'stay_month' => '2026-11',
        'reply' => 'Terima kasih, Kak Rina.',
        'replied_at' => '2026-12-01T09:00:00+07:00',
    ]);
    $this->get('http://dominic.example.test/')->assertOk()
        ->assertSee('Ulasan dari aplikasi.')
        ->assertSee('Terima kasih, Kak Rina.');

    // Pemilik booking melihat status dan balasannya di detail booking.
    $this->getJson(MobileBooking::API.'me/bookings/'.$booking->code)->assertOk()
        ->assertJsonPath('data.review.status', 'published')
        ->assertJsonPath('data.review.reply', 'Terima kasih, Kak Rina.')
        ->assertJsonPath('data.review.replied_at', '2026-12-01T09:00:00+07:00');
});

it('berbagi satu ulasan per booking dengan formulir ulasan situs', function (): void {
    $fromApp = stayedBooking();
    $fromSite = stayedBooking('2026-11-20');
    $siteForm = fn (Booking $booking): string => 'http://dominic.example.test'
        .URL::signedRoute('reviews.create', ['code' => $booking->code], absolute: false);

    // Ulasan dari aplikasi: formulir situs untuk booking itu menyatakan ulasannya sudah diterima dan tidak menambah ulasan.
    postBookingReview($fromApp->code, ['rating' => 5, 'comment' => 'Dari aplikasi.'])->assertCreated();
    $this->get($siteForm($fromApp))->assertOk()->assertSee('Ulasan untuk booking ini sudah kami terima.');
    $this->post($siteForm($fromApp), ['rating' => 1, 'comment' => 'Dari situs.'])->assertRedirect();

    // Ulasan dari situs: aplikasi menampilkannya di detail booking dan menolak ulasan kedua.
    $this->post($siteForm($fromSite), ['rating' => 4, 'comment' => 'Lewat email undangan.'])->assertRedirect();
    $this->getJson(MobileBooking::API.'me/bookings/'.$fromSite->code)->assertOk()
        ->assertJsonPath('data.reviewable', false)
        ->assertJsonPath('data.review.comment', 'Lewat email undangan.')
        ->assertJsonPath('data.review.status', 'pending');
    postBookingReview($fromSite->code, ['rating' => 5])->assertConflict()->assertJsonPath('error.code', 'REVIEW_ALREADY_SUBMITTED');

    expect(sentReviews()->orderBy('id')->pluck('comment')->all())->toBe(['Dari aplikasi.', 'Lewat email undangan.']);
});
