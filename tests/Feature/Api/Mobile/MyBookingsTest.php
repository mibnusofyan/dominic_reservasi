<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\SettleBooking;
use App\Domain\Catalog\Room;
use App\Domain\Member\Member;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use App\Http\Api\Mobile\Middleware\Idempotent;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\MobileAccount;
use Tests\Support\MobileBooking;
use Tests\Support\MobileCatalog;

/*
 * Riwayat, detail, status bayar, dan invoice booking member (docs/mobile/KONTRAK-API.md §5.5–§5.6).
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
 * Booking aplikasi lewat POST /bookings; mengembalikan kodenya.
 *
 * @param  array<string, mixed>  $overrides
 */
function placeMobileBooking(array $overrides = [], string $key = MobileBooking::KEY): string
{
    $member = Member::query()->findOrFail(MobileAccount::MEMBER_ID);

    return (string) test()->postJson(MobileBooking::API.'bookings', MobileBooking::body($member, $overrides), [Idempotent::HEADER => $key])
        ->assertCreated()
        ->json('data.code');
}

it('mendaftar semua booking member, terbaru lebih dulu, dari situs maupun aplikasi', function (): void {
    $web = bookNights(Room::query()->findOrFail(11), ['2026-12-20'], 1, BookingStatus::Paid, member: $this->member);
    $code = placeMobileBooking();

    $response = $this->getJson(MobileBooking::API.'me/bookings')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect(array_column($response->json('data'), 'code'))->toBe([$code, $web->code])
        ->and(array_column($response->json('data'), 'source'))->toBe(['mobile', 'web'])
        ->and($response->json('meta'))->toBe(['page' => 1, 'per_page' => 20, 'total' => 2])
        ->and($response->json('data.0'))->toMatchArray([
            'status' => 'awaiting_payment',
            'hotel' => ['id' => 1, 'name' => 'Dominic Hotel Purwokerto'],
            'room' => ['id' => 11, 'name' => 'Deluxe Double', 'bed_type' => 'double'],
            'check_in' => '2026-12-04',
            'check_out' => '2026-12-06',
            'nights' => 2,
            'rooms' => 1,
            'guests' => 2,
            'amount_due' => 930_000,
        ])
        ->and($response->json('data.0.image.thumb'))->toStartWith('https://example.test/storage/')
        ->and($response->json('data.0'))->not->toHaveKey('payment_url');

    $this->getJson(MobileBooking::API.'me/bookings?per_page=1&page=2')->assertOk()
        ->assertJsonPath('data.0.code', $web->code)
        ->assertJsonPath('meta', ['page' => 2, 'per_page' => 1, 'total' => 2]);
});

it('menjawab rincian satu booking aplikasi', function (): void {
    promoCode();
    $code = placeMobileBooking(['extrabeds' => 1, 'promo_code' => 'HEMAT50', 'pickup_point' => 'terminal']);

    $response = $this->getJson(MobileBooking::API.'me/bookings/'.$code)->assertOk();

    expect($response->json('data'))->toMatchArray([
        'code' => $code,
        'guest_name' => 'Rina Wulandari',
        'guest_email' => MobileAccount::EMAIL,
        'guest_phone' => '0812-3456-7890',
        'extrabeds' => 1,
        'pickup_point' => 'terminal',
        'special_request' => null,
        'nightly_prices' => [['date' => '2026-12-04', 'price' => 450_000], ['date' => '2026-12-05', 'price' => 480_000]],
        'room_subtotal' => 930_000,
        'extrabed_total' => 325_000,
        'discount' => ['type' => 'promo_code', 'label' => 'Kode HEMAT50', 'amount' => 50_000],
        'discount_total' => 50_000,
        'total' => 1_205_000,
        'fee' => 0,
        'amount_due' => 1_205_000,
        'paid_at' => null,
        'cancelled_at' => null,
        'payment_received_after_close' => false,
    ])->and($response->json('data.payment_url'))->toStartWith('https://example.test/mobile/fake-payment/');
});

it('tidak membuka booking member lain', function (string $path): void {
    $other = bookNights(Room::query()->findOrFail(11), ['2026-12-20'], 1, BookingStatus::Paid);

    $this->getJson(MobileBooking::API.'me/bookings/'.$other->code.$path)->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
})->with(['detail' => [''], 'status bayar' => ['/payment-status'], 'invoice' => ['/invoice']]);

it('memetakan status booking untuk aplikasi', function (BookingStatus $status, array $attributes, string $expected, bool $payable): void {
    $code = placeMobileBooking();
    Booking::query()->where('code', $code)->update(['status' => $status, ...$attributes]);

    $response = $this->getJson(MobileBooking::API.'me/bookings/'.$code)->assertOk()->assertJsonPath('data.status', $expected);

    expect($response->json('data.payment_url') !== null)->toBe($payable);
})->with([
    'menunggu, sebelum batas bayar' => [BookingStatus::Pending, [], 'awaiting_payment', true],
    'menunggu, lewat batas bayar sebelum bookings:expire' => [BookingStatus::Pending, ['expires_at' => '2026-11-30 08:59:59'], 'expired', false],
    'lunas, check-out hari ini' => [BookingStatus::Paid, ['check_in_date' => '2026-11-29', 'check_out_date' => '2026-11-30'], 'paid', false],
    'lunas, check-out sudah lewat' => [BookingStatus::Paid, ['check_in_date' => '2026-11-28', 'check_out_date' => '2026-11-29'], 'completed', false],
    'kedaluwarsa' => [BookingStatus::Expired, [], 'expired', false],
    'gagal' => [BookingStatus::Failed, [], 'failed', false],
    'dibatalkan staf' => [BookingStatus::Cancelled, ['cancelled_at' => '2026-11-30 08:00:00'], 'cancelled', false],
]);

it('menandai pembayaran yang masuk setelah tagihan ditutup', function (): void {
    $code = placeMobileBooking();
    $booking = Booking::query()->where('code', $code)->sole();
    $booking->update(['status' => BookingStatus::Expired]);
    Payment::query()->where('booking_id', $booking->id)->update(['status' => PaymentStatus::Expired, 'paid_amount' => 930_000]);

    $this->getJson(MobileBooking::API.'me/bookings/'.$code)->assertOk()
        ->assertJsonPath('data.status', 'expired')
        ->assertJsonPath('data.payment_received_after_close', true);
});

describe('payment-status', function (): void {
    it('membaca status dari database untuk pembayaran tiruan', function (): void {
        Http::fake();
        $code = placeMobileBooking();

        $this->getJson(MobileBooking::API.'me/bookings/'.$code.'/payment-status')->assertOk()
            ->assertJsonPath('data.code', $code)
            ->assertJsonPath('data.status', 'awaiting_payment')
            ->assertJsonPath('data.expires_at', '2026-11-30T09:30:00+07:00')
            ->assertJsonPath('data.paid_at', null);

        Http::assertNothingSent();
    });

    it('bertanya ke Doku untuk tagihan berumur 60 detik, paling sering sekali per 15 detik', function (): void {
        useDokuSandbox();
        $payment = pendingDokuPayment(Room::query()->findOrFail(11), createdAt: CarbonImmutable::now()->subSeconds(30), member: $this->member);
        $code = (string) $payment->invoice_number;
        Http::fake(['api-sandbox.doku.com/orders/v1/status/*' => Http::response(dokuStatusBody($code, 300_000, 'PENDING'))]);
        $url = MobileBooking::API.'me/bookings/'.$code.'/payment-status';

        // Tagihan baru: belum ditanyakan, sesuai anjuran Doku.
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'awaiting_payment');
        Http::assertNothingSent();

        $this->travel(31)->seconds();
        $this->getJson($url)->assertOk();
        $this->getJson($url)->assertOk();
        Http::assertSentCount(1);

        $this->travel(15)->seconds();
        $this->getJson($url)->assertOk();
        Http::assertSentCount(2);
    });

    it('melunasi booking bila Doku mencatat pembayarannya, lewat jalur notifikasi', function (): void {
        useDokuSandbox();
        $payment = pendingDokuPayment(Room::query()->findOrFail(11), member: $this->member);
        $code = (string) $payment->invoice_number;
        Http::fake(['api-sandbox.doku.com/orders/v1/status/*' => Http::response(dokuStatusBody($code, 300_000))]);

        $this->getJson(MobileBooking::API.'me/bookings/'.$code.'/payment-status')->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.payment_url', null)
            ->assertJsonPath('data.paid_at', '2026-11-30T09:00:00+07:00');

        expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
            ->and(Booking::query()->findOrFail($payment->booking_id)->status)->toBe(BookingStatus::Paid);
    });

    it('tetap menjawab status terakhir bila Doku tidak bisa dihubungi', function (): void {
        useDokuSandbox();
        $payment = pendingDokuPayment(Room::query()->findOrFail(11), member: $this->member);
        Http::fake(fn () => throw new ConnectionException('Tidak bisa terhubung.'));

        $this->getJson(MobileBooking::API.'me/bookings/'.$payment->invoice_number.'/payment-status')->assertOk()
            ->assertJsonPath('data.status', 'awaiting_payment');
    });

    it('membatasi 20 permintaan per menit per member', function (): void {
        $code = placeMobileBooking();

        foreach (range(1, 20) as $attempt) {
            $this->getJson(MobileBooking::API.'me/bookings/'.$code.'/payment-status')->assertOk();
        }

        $this->getJson(MobileBooking::API.'me/bookings/'.$code.'/payment-status')->assertTooManyRequests();
    });
});

describe('invoice', function (): void {
    it('mengirim invoice PDF situs untuk booking lunas', function (): void {
        $code = placeMobileBooking();
        $payment = Payment::query()->where('invoice_number', $code)->sole();
        app(SettleBooking::class)->paid($payment, $payment->amount, 'fake');

        $response = $this->get(MobileBooking::API.'me/bookings/'.$code.'/invoice')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertDownload('invoice-'.$code.'.pdf');

        expect(substr((string) $response->getContent(), 0, 5))->toBe('%PDF-');
    });

    it('tidak ada untuk booking yang belum lunas', function (): void {
        $code = placeMobileBooking();

        $this->getJson(MobileBooking::API.'me/bookings/'.$code.'/invoice')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
        $this->getJson(MobileBooking::API.'me/bookings/'.$code)->assertOk()->assertJsonPath('data.invoice_url', null);
    });

    it('memberi alamat invoice bertanda tangan untuk browser, yang berlaku 30 menit tanpa token', function (): void {
        $code = placeMobileBooking();
        $payment = Payment::query()->where('invoice_number', $code)->sole();
        app(SettleBooking::class)->paid($payment, $payment->amount, 'fake');

        $url = (string) $this->getJson(MobileBooking::API.'me/bookings/'.$code)->assertOk()->json('data.invoice_url');

        expect($url)->toStartWith('https://example.test/mobile/invoice/'.$code.'?expires=');

        $this->flushHeaders();
        $local = str_replace('https://example.test', 'http://localhost', $url);
        $this->get($local)->assertOk()->assertDownload('invoice-'.$code.'.pdf');
        $this->get('http://localhost/mobile/invoice/'.$code)->assertForbidden();

        $this->travel(31)->minutes();
        $this->get($local)->assertForbidden();
    });
});

it('ikut menampilkan booking impor dan situs di hotel lain dalam cakupan', function (): void {
    $booking = bookNights(Room::query()->findOrFail(11), ['2026-09-01'], 1, BookingStatus::Paid, member: $this->member);
    $booking->forceFill(['source' => BookingSource::Web])->save();

    $this->getJson(MobileBooking::API.'me/bookings/'.$booking->code)->assertOk()
        ->assertJsonPath('data.source', 'web')
        ->assertJsonPath('data.status', 'completed');
});
