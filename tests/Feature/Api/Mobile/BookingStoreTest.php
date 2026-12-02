<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\PickupPoint;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Payment\PaymentStatus;
use App\Http\Api\Mobile\Middleware\Idempotent;
use App\Http\Api\Mobile\Support\IdempotencyKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\MobileAccount;
use Tests\Support\MobileBooking;
use Tests\Support\MobileCatalog;

/*
 * POST /bookings (docs/mobile/KONTRAK-API.md §5.3): booking aplikasi lewat PlaceBooking situs, dengan Idempotency-Key.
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
 * @param  array<string, mixed>  $overrides
 */
function mobileBook(array $overrides = [], ?string $key = MobileBooking::KEY): TestResponse
{
    $member = Member::query()->findOrFail(MobileAccount::MEMBER_ID);

    return test()->postJson(MobileBooking::API.'bookings', MobileBooking::body($member, $overrides), $key === null ? [] : [Idempotent::HEADER => $key]);
}

it('membuat booking aplikasi yang menunggu pembayaran, seperti checkout situs', function (): void {
    $response = mobileBook([
        'pickup_point' => 'station',
        'special_request' => '  Kamar di lantai atas  ',
        'phone' => '0812 9999 0000',
    ])->assertCreated()->assertHeader('Cache-Control', 'no-store, private');

    $booking = mobileBookings()->with('payments')->sole();

    expect($booking->source)->toBe(BookingSource::Mobile)
        ->and($booking->member_id)->toBe(MobileAccount::MEMBER_ID)
        ->and($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->locale)->toBe('id')
        ->and($booking->pickup_point)->toBe(PickupPoint::Station)
        ->and($booking->special_request)->toBe('Kamar di lantai atas')
        ->and($booking->guest_phone)->toBe('0812 9999 0000')
        ->and($booking->payments->sole()->status)->toBe(PaymentStatus::Pending)
        // Profil yang sudah punya telepon tidak diubah.
        ->and($this->member->refresh()->phone)->toBe('0812-3456-7890');

    expect($response->json('data'))->toMatchArray([
        'code' => $booking->code,
        'source' => 'mobile',
        'status' => 'awaiting_payment',
        'room_subtotal' => 930_000,
        'amount_due' => 930_000,
        'pickup_point' => 'station',
        'special_request' => 'Kamar di lantai atas',
        'expires_at' => '2026-11-30T09:30:00+07:00',
        'created_at' => '2026-11-30T09:00:00+07:00',
    ])
        ->and($response->json('data.payment_url'))->toStartWith('https://example.test/mobile/fake-payment/'.$booking->code.'?expires=');
});

it('menyimpan telepon checkout ke profil yang belum punya telepon', function (): void {
    $this->member->forceFill(['phone' => null])->save();

    mobileBook(['phone' => '0812 9999 0000'])->assertCreated();

    expect($this->member->refresh()->phone)->toBe('0812 9999 0000');
});

it('mengabaikan penjemputan di hotel yang tidak menyediakannya', function (): void {
    Hotel::query()->whereKey(1)->update(['offers_pickup' => false]);

    mobileBook(['pickup_point' => 'terminal'])->assertCreated()->assertJsonPath('data.pickup_point', null);
});

it('memeriksa data tamu dengan aturan checkout situs', function (array $overrides, array $fields): void {
    $response = mobileBook($overrides)->assertUnprocessable();

    expect(array_keys($response->json('error.fields')))->toBe($fields);
})->with([
    'telepon 10 digit' => [['phone' => '0812345678'], ['phone']],
    'telepon dengan huruf' => [['phone' => '0812-ABCD-7890'], ['phone']],
    'nama tamu kosong' => [['guest_name' => '   '], ['guest_name']],
    'titik penjemputan tidak dikenal' => [['pickup_point' => 'bandara'], ['pickup_point']],
    'permintaan khusus terlalu panjang' => [['special_request' => str_repeat('a', 501)], ['special_request']],
    'tagihan tidak ada' => [['expected_amount' => 'banyak'], ['expected_amount']],
]);

it('menerima telepon 11 digit, batas bawah checkout situs', function (): void {
    mobileBook(['phone' => '08123456789'])->assertCreated();
});

it('menolak member yang emailnya belum terverifikasi', function (): void {
    $this->member->forceFill(['email_verified_at' => null])->save();

    mobileBook()->assertForbidden()->assertJsonPath('error.code', 'EMAIL_NOT_VERIFIED');

    expect(mobileBookings()->count())->toBe(0);
});

it('menjawab rincian baru bila harga berubah di antara quote dan pesan', function (): void {
    mobileBook(['expected_amount' => 900_000])
        ->assertConflict()
        ->assertJsonPath('error.code', 'PRICE_CHANGED')
        ->assertJsonPath('error.quote.amount_due', 930_000)
        ->assertJsonPath('error.quote.bookable', true);

    expect(mobileBookings()->count())->toBe(0);
});

it('menolak bila kamar terakhir sudah dipesan orang lain', function (): void {
    $body = MobileBooking::body($this->member);
    bookNights(Room::query()->findOrFail(11), ['2026-12-04', '2026-12-05'], 3, BookingStatus::Pending);

    mobileBook(['expected_amount' => $body['expected_amount']])
        ->assertConflict()
        ->assertJsonPath('error.code', 'ROOM_UNAVAILABLE')
        ->assertJsonPath('error.availability_status', 'sold_out')
        ->assertJsonPath('error.message', 'Kamar ini sudah habis untuk tanggal ini. Pilih kamar atau tanggal lain.');

    expect(mobileBookings()->count())->toBe(0);
});

it('menolak extrabed di kamar yang tidak mengizinkannya dan extrabed yang habis', function (): void {
    $room = roomFor(Hotel::query()->findOrFail(1), ['allows_extrabed' => false]);
    ratesFrom($room, CarbonImmutable::parse('2026-12-04'), [400_000, 400_000]);

    mobileBook(['room_id' => $room->id, 'extrabeds' => 1])->assertUnprocessable()->assertJsonPath('error.code', 'EXTRABED_NOT_ALLOWED');

    $body = MobileBooking::body($this->member, ['extrabeds' => 2]);
    bookNights(Room::query()->findOrFail(11), ['2026-12-04', '2026-12-05'], 1, BookingStatus::Paid, extrabeds: 2);

    mobileBook(['extrabeds' => 2, 'expected_amount' => $body['expected_amount']], 'a9b8c7d6-e5f4-4a3b-9c2d-1e0f9a8b7c6d')
        ->assertConflict()
        ->assertJsonPath('error.code', 'EXTRABED_UNAVAILABLE');
});

it('menolak kode promo yang tidak bisa dipakai, dengan alasannya dan rincian baru', function (): void {
    promoCode(['ends_on' => '2026-11-29']);

    mobileBook(['promo_code' => 'HEMAT50', 'expected_amount' => 880_000])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'PROMO_CODE_REJECTED')
        ->assertJsonPath('error.promo_problem', 'ended')
        ->assertJsonPath('error.message', 'Masa berlaku kode promo ini sudah habis.')
        ->assertJsonPath('error.quote.promo.problem', 'ended')
        ->assertJsonPath('error.quote.amount_due', 930_000);

    expect(mobileBookings()->count())->toBe(0);
});

it('mencatat kode promo booking aplikasi untuk kuotanya, seperti booking situs', function (): void {
    promoCode(['quota' => 1]);

    mobileBook(['promo_code' => 'HEMAT50'])->assertCreated()
        ->assertJsonPath('data.discount', ['type' => 'promo_code', 'label' => 'Kode HEMAT50', 'amount' => 50_000])
        ->assertJsonPath('data.amount_due', 880_000);

    $other = Member::factory()->create(['email_verified_at' => now()]);
    app('auth')->forgetGuards();

    $this->withToken(MobileAccount::token($other))
        ->postJson(MobileBooking::API.'bookings/quote', MobileBooking::quoteBody(['promo_code' => 'HEMAT50']))
        ->assertOk()
        ->assertJsonPath('data.promo.problem', 'quota_reached');
});

it('menjawab 503 bila pembayaran hotel belum diatur, tanpa membuat booking', function (): void {
    useDokuSandbox();
    config(['payment.doku.client_id' => '']);
    Http::fake();

    mobileBook()->assertStatus(503)->assertJsonPath('error.code', 'PAYMENT_NOT_CONFIGURED');

    expect(mobileBookings()->count())->toBe(0);
    Http::assertNothingSent();
});

it('menandai booking gagal dan menjawab 502 bila Doku tidak membuat halaman bayar; kuncinya boleh dipakai lagi', function (): void {
    useDokuSandbox();
    Http::fake(['api-sandbox.doku.com/checkout/v1/payment' => Http::sequence()
        ->push(['message' => ['GAGAL']], 500)
        ->push(MobileBooking::dokuCheckoutBody())]);

    mobileBook()->assertStatus(502)->assertJsonPath('error.code', 'PAYMENT_PROVIDER_UNAVAILABLE');

    expect(mobileBookings()->sole()->status)->toBe(BookingStatus::Failed)
        ->and(IdempotencyKey::query()->count())->toBe(0);

    mobileBook()->assertCreated()->assertJsonPath('data.payment_url', MobileBooking::DOKU_PAGE);
    expect(mobileBookings()->count())->toBe(2);
});

it('meminta Doku kembali ke halaman /mobile/return booking itu setelah membayar', function (): void {
    useDokuSandbox();
    MobileBooking::fakeDokuCheckout();

    $code = mobileBook()->assertCreated()->json('data.code');

    Http::assertSent(fn (Request $request): bool => $request['order']['callback_url'] === 'https://example.test/mobile/return/'.$code
        && $request['order']['invoice_number'] === $code);
});

describe('Idempotency-Key', function (): void {
    it('mengirim ulang jawaban pertama untuk kunci dan isi yang sama, tanpa booking kedua', function (): void {
        $first = mobileBook()->assertCreated();
        $again = mobileBook()->assertCreated()->assertHeader(Idempotent::REPLAYED_HEADER, 'true');

        expect($again->getContent())->toBe($first->getContent())
            ->and(mobileBookings()->count())->toBe(1);
        $first->assertHeaderMissing(Idempotent::REPLAYED_HEADER);
    });

    it('menolak kunci yang sama untuk isi yang berbeda', function (): void {
        mobileBook()->assertCreated();

        mobileBook(['guests' => 1])->assertUnprocessable()->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REUSED');

        expect(mobileBookings()->count())->toBe(1);
    });

    it('wajib berisi UUID', function (?string $key): void {
        mobileBook(key: $key)->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.fields.idempotency_key.0', 'Header Idempotency-Key wajib berisi UUID.');

        expect(mobileBookings()->count())->toBe(0);
    })->with(['tanpa header' => [null], 'bukan UUID' => ['pesanan-1']]);

    it('menjawab 409 selama permintaan pertama dengan kunci yang sama masih berjalan', function (): void {
        IdempotencyKey::query()->create([
            'member_id' => MobileAccount::MEMBER_ID,
            'key' => MobileBooking::KEY,
            'endpoint' => 'POST mobile.bookings.store',
            'request_hash' => str_repeat('0', 64),
            'state' => IdempotencyKey::PROCESSING,
        ]);

        // Isinya berbeda dari permintaan pertama, jadi yang dijawab IDEMPOTENCY_KEY_REUSED; dengan isi yang sama, 409.
        mobileBook()->assertUnprocessable()->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REUSED');

        IdempotencyKey::query()->update(['request_hash' => hash('sha256', 'POST mobile.bookings.store|'.json_encode(sortedBody($this->member)))]);

        mobileBook()->assertConflict()->assertJsonPath('error.code', 'REQUEST_IN_PROGRESS');

        // Lima menit tanpa selesai: permintaan pertama dianggap terhenti, dan kuncinya dipakai lagi.
        $this->travel(5)->minutes();

        mobileBook()->assertCreated();
        expect(mobileBookings()->count())->toBe(1);
    });

    it('tidak menyimpan jawaban galat, jadi isi yang diperbaiki boleh memakai kunci yang sama', function (): void {
        mobileBook(['expected_amount' => 900_000])->assertConflict();

        mobileBook()->assertCreated();
        expect(mobileBookings()->count())->toBe(1);
    });

    it('berlaku per member', function (): void {
        mobileBook()->assertCreated();

        $other = Member::factory()->create(['email_verified_at' => now(), 'phone' => '0812 1111 2222']);
        app('auth')->forgetGuards();
        $this->withToken(MobileAccount::token($other))
            ->postJson(MobileBooking::API.'bookings', MobileBooking::body($other), [Idempotent::HEADER => MobileBooking::KEY])
            ->assertCreated()
            ->assertHeaderMissing(Idempotent::REPLAYED_HEADER);

        expect(mobileBookings()->count())->toBe(2);
    });
});

it('membatasi 10 permintaan booking per jam per member', function (): void {
    foreach (range(1, 10) as $attempt) {
        mobileBook(key: null)->assertUnprocessable();
    }

    mobileBook(key: null)->assertTooManyRequests()->assertJsonPath('error.code', 'RATE_LIMITED');
});

/**
 * Booking dari aplikasi; katalog contoh sudah punya satu booking situs untuk ulasannya.
 *
 * @return Builder<Booking>
 */
function mobileBookings(): Builder
{
    return Booking::query()->where('source', BookingSource::Mobile);
}

/**
 * Isian contoh dengan kunci diurutkan, seperti yang di-hash middleware Idempotent.
 *
 * @return array<string, mixed>
 */
function sortedBody(Member $member): array
{
    $body = MobileBooking::body($member);
    ksort($body);

    return $body;
}
