<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingNotifier;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Payment\Doku\DokuAccounts;
use App\Domain\Payment\Doku\DokuGateway;
use App\Domain\Payment\Doku\DokuSignature;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentLog;
use App\Domain\Payment\PaymentLogType;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Payment\PaymentUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * Pembuatan halaman bayar Doku Checkout dan pilihan kredensialnya. Semua panggilan ke Doku dipalsukan; tanda tangannya
 * dicocokkan dengan contoh yang dihitung terpisah dari kode ini.
 */

beforeEach(function (): void {
    $this->freezeSecond();
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->checkIn = CarbonImmutable::today()->addDays(10);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin', 'capacity' => 2]);
    ratesFrom($this->room, $this->checkIn, [300_000, 350_000], allotment: 2);
    $this->member = Member::factory()->create(['email' => 'tamu@example.test']);
    useDokuSandbox();
});

function dokuBookingRequest(object $test, string $guestName = 'Siti Aminah', ?string $phone = '0812 3456 7890', int $expected = 650_000): BookingRequest
{
    return new BookingRequest(
        hotel: $test->hotel,
        room: $test->room,
        stay: new Stay($test->checkIn, 2, 1, 2),
        extrabeds: 0,
        pickupPoint: null,
        specialRequest: null,
        guestName: $guestName,
        guestPhone: $phone,
        expectedAmount: $expected,
        promoCode: null,
    );
}

/**
 * Jawaban Doku untuk halaman bayar baru, dengan data tamu dan header seperti jawaban sungguhan.
 *
 * @return array<string, mixed>
 */
function dokuCheckoutBody(string $invoice): array
{
    return [
        'message' => ['SUCCESS'],
        'response' => [
            'order' => ['amount' => '650000', 'invoice_number' => $invoice, 'currency' => 'IDR', 'session_id' => 'sesi-1'],
            'payment' => [
                'payment_due_date' => 29,
                'token_id' => 'token-halaman-1',
                'url' => 'https://sandbox.doku.com/checkout-link-v2/token-halaman-1',
                'expired_date' => '20261126103000',
            ],
            'customer' => ['name' => 'Siti Aminah', 'email' => 'tamu@example.test', 'phone' => '6281234567890'],
            'headers' => ['request_id' => 'r-1', 'signature' => 'HMACSHA256=abc', 'date' => '2026-11-26T03:00:00Z', 'client_id' => DOKU_TEST_CLIENT_ID],
        ],
    ];
}

function fakeDokuCheckout(string $host = 'api-sandbox.doku.com'): void
{
    Http::fake([$host.'/checkout/v1/payment' => fn (Request $request) => Http::response(dokuCheckoutBody((string) $request['order']['invoice_number']))]);
}

it('menandatangani permintaan seperti contoh yang dihitung terpisah', function (): void {
    $body = '{"order":{"amount":15000,"invoice_number":"DM-7K3QXM"}}';
    $header = ['MCH-0001-10791114622547', 'cc682442-6c22-493e-8121-b9ef6b3fa728', '2020-10-21T03:38:28Z'];
    $secret = 'SK-uji-bukan-rahasia-123';
    $signature = 'HMACSHA256=YqBMRKSrTd3+BhjR6sDOJV47o+vHpdHhkX2NJc+POqE=';

    expect(DokuSignature::digest($body))->toBe('2HhBLoLFJnYYhRHJqfh/mcku2ZKzLgckxJdRn0MUlgY=')
        ->and(DokuSignature::make(...$header, target: '/checkout/v1/payment', body: $body, secretKey: $secret))->toBe($signature)
        // Permintaan tanpa isi tidak memakai Digest.
        ->and(DokuSignature::make(...$header, target: '/orders/v1/status/DM-7K3QXM', body: null, secretKey: $secret))
        ->toBe('HMACSHA256=+16UDJw5XA7HuxwDBTb517avz3Yvfohp4SvEC9mGOR8=');

    expect(DokuSignature::verify($signature, ...$header, target: '/checkout/v1/payment', body: $body, secretKey: $secret))->toBeTrue()
        ->and(DokuSignature::verify($signature, ...$header, target: '/checkout/v1/payment', body: $body.' ', secretKey: $secret))->toBeFalse()
        ->and(DokuSignature::verify($signature, ...$header, target: '/payments/doku/notification', body: $body, secretKey: $secret))->toBeFalse()
        ->and(DokuSignature::verify($signature, ...$header, target: '/checkout/v1/payment', body: $body, secretKey: $secret.'x'))->toBeFalse()
        ->and(DokuSignature::verify($signature, 'MCH-LAIN', $header[1], $header[2], '/checkout/v1/payment', $body, $secret))->toBeFalse()
        ->and(DokuSignature::verify($signature, $header[0], 'permintaan-lain', $header[2], '/checkout/v1/payment', $body, $secret))->toBeFalse()
        ->and(DokuSignature::verify($signature, $header[0], $header[1], '2020-10-21T03:38:29Z', '/checkout/v1/payment', $body, $secret))->toBeFalse()
        ->and(DokuSignature::verify('', ...$header, target: '/checkout/v1/payment', body: $body, secretKey: $secret))->toBeFalse();
});

it('membuat halaman bayar Doku bertanda tangan, dengan batas bayar sebelum booking kedaluwarsa', function (): void {
    fakeDokuCheckout();

    $payment = app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this, "Siti  Aminah-O'Neil 2"));
    $code = $payment->booking->code;
    // Halaman status booking di domain hotelnya, dengan skema dan port request yang sedang berjalan.
    $statusUrl = app(BookingNotifier::class)->statusUrl($payment->booking);
    expect($statusUrl)->toStartWith('http://satu.dominicgroups.test')->toEndWith('/bookings/'.$code);

    expect($payment->fresh())
        ->gateway->toBe(GatewayCode::Doku)
        ->checkout_url->toBe('https://sandbox.doku.com/checkout-link-v2/token-halaman-1')
        ->gateway_reference->toBeNull()
        // Kredensial sandbox dari .env tidak punya akun di database.
        ->payment_account_id->toBeNull()
        ->status->toBe(PaymentStatus::Pending);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($code, $statusUrl): bool {
        $requestId = $request->header('Request-Id')[0] ?? '';
        $timestamp = $request->header('Request-Timestamp')[0] ?? '';

        expect($request->method())->toBe('POST')
            ->and($request->url())->toBe('https://api-sandbox.doku.com/checkout/v1/payment')
            ->and($request->header('Content-Type'))->toBe(['application/json'])
            ->and($request->header('Client-Id'))->toBe([DOKU_TEST_CLIENT_ID])
            ->and($requestId)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/')
            ->and($timestamp)->toBe(now('UTC')->format('Y-m-d\TH:i:s\Z'))
            ->and($request->header('Signature'))
            ->toBe([DokuSignature::make(DOKU_TEST_CLIENT_ID, $requestId, $timestamp, '/checkout/v1/payment', $request->body(), DOKU_TEST_SECRET)])
            ->and(json_decode($request->body(), true))->toBe([
                'order' => [
                    'amount' => 650_000,
                    'invoice_number' => $code,
                    'currency' => 'IDR',
                    'callback_url' => $statusUrl,
                    'auto_redirect' => true,
                    'language' => 'ID',
                    'line_items' => [['name' => 'Hotel Satu Deluxe Twin', 'price' => 650_000, 'quantity' => 1]],
                ],
                // 30 menit batas booking, dikurangi semenit.
                'payment' => ['payment_due_date' => 29],
                'customer' => ['name' => 'Siti Aminah O Neil', 'email' => 'tamu@example.test', 'phone' => '6281234567890'],
            ]);

        return true;
    });

    $log = PaymentLog::query()->sole();
    expect($log)
        ->payment_id->toBe($payment->id)
        ->type->toBe(PaymentLogType::Create)
        ->http_status->toBe(200)
        ->request->toBe([
            'order' => ['invoice_number' => $code, 'amount' => 650_000, 'currency' => 'IDR', 'language' => 'ID', 'auto_redirect' => true],
            'payment' => ['payment_due_date' => 29],
        ])
        ->response->toBe([
            'message' => ['SUCCESS'],
            'response' => [
                'order' => ['invoice_number' => $code, 'amount' => '650000', 'currency' => 'IDR'],
                'payment' => ['payment_due_date' => 29, 'expired_date' => '20261126103000'],
            ],
        ]);

    // Data tamu, alamat halaman bayar, dan kredensial tidak pernah tercatat.
    expect((string) json_encode([$log->request, $log->response]))
        ->not->toContain('Siti')
        ->not->toContain('tamu@example.test')
        ->not->toContain('628123')
        ->not->toContain('token-halaman')
        ->not->toContain('HMACSHA256')
        ->not->toContain(DOKU_TEST_CLIENT_ID);
});

it('memakai bahasa booking, dan melewati isian tamu yang tidak memenuhi format Doku', function (): void {
    fakeDokuCheckout();
    app()->setLocale('en');
    $this->member->forceFill(['email' => str_repeat('a', 117).'@example.test'])->save();

    app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this, '123 !!', '0812345678901234567'));

    Http::assertSent(fn (Request $request): bool => $request['order']['language'] === 'EN'
        && $request['order']['line_items'][0]['name'] === 'Hotel Satu Deluxe Twin'
        && ! array_key_exists('customer', $request->data()));
});

it('menagih biaya admin di rincian barang, sama dengan nominal tagihan', function (): void {
    fakeDokuCheckout();
    PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => null, 'client_id' => 'MCH-GRUP', 'secret_key' => 'rahasia-grup',
        'fee' => 4_500, 'due_minutes' => 30]);

    $payment = app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this, expected: 654_500));

    expect($payment->amount)->toBe(654_500)
        ->and($payment->booking->total)->toBe(650_000);
    Http::assertSent(fn (Request $request): bool => $request['order']['amount'] === 654_500
        && $request['order']['line_items'] === [['name' => 'Hotel Satu Deluxe Twin', 'price' => 654_500, 'quantity' => 1]]);
});

it('menulis nama barang tanpa simbol, atau kode booking bila tidak ada yang tersisa', function (): void {
    fakeDokuCheckout();
    $gateway = app(DokuGateway::class);
    $named = pendingDokuPayment(roomFor($this->hotel, ['name' => 'Deluxe Twin (With Breakfast) & Café']));
    $gateway->createCheckout($named, Booking::query()->findOrFail($named->booking_id));

    $this->hotel->update(['name' => '—']);
    $bare = pendingDokuPayment(roomFor($this->hotel, ['name' => '(—)']));
    $bareBooking = Booking::query()->findOrFail($bare->booking_id);
    $gateway->createCheckout($bare, $bareBooking);

    $names = Http::recorded()->map(fn (array $pair): mixed => $pair[0]['order']['line_items'][0]['name'])->all();
    expect($names)->toBe(['Hotel Satu Deluxe Twin With Breakfast Cafe', 'Booking '.str_replace('-', ' ', $bareBooking->code)]);
});

it('tidak memanggil Doku bila akun untuk hotelnya tidak ada', function (): void {
    config(['payment.doku.client_id' => '']);
    Http::fake();
    $payment = pendingDokuPayment($this->room);

    expect(fn () => app(DokuGateway::class)->createCheckout($payment, Booking::query()->findOrFail($payment->booking_id)))
        ->toThrow(PaymentUnavailable::class, 'Akun Doku belum diatur.');

    Http::assertNothingSent();
});

it('menandai booking gagal bila Doku menjawab galat, walau jawabannya memuat alamat halaman bayar', function (): void {
    Http::fake(['api-sandbox.doku.com/*' => Http::response(dokuCheckoutBody('DM-APAPUN'), 500)]);

    expect(fn () => app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this)))
        ->toThrow(PaymentUnavailable::class, 'Doku tidak membuat halaman bayar (HTTP 500).');

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Failed);
});

it('memberi Doku paling sedikit satu menit untuk tagihan yang hampir kedaluwarsa', function (): void {
    fakeDokuCheckout();
    $payment = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->addSeconds(61));
    $booking = Booking::query()->findOrFail($payment->booking_id);

    app(DokuGateway::class)->createCheckout($payment, $booking);
    $payment->forceFill(['expires_at' => CarbonImmutable::now()->addSeconds(30)])->save();
    app(DokuGateway::class)->createCheckout($payment, $booking);
    $payment->forceFill(['expires_at' => CarbonImmutable::now()->addSeconds(121)])->save();
    app(DokuGateway::class)->createCheckout($payment, $booking);

    $dueDates = Http::recorded()->map(fn (array $pair): mixed => $pair[0]['payment']['payment_due_date'])->all();
    expect($dueDates)->toBe([1, 1, 2]);
});

it('menunggu jawaban Doku paling lama sesuai config, dan mencatat galat yang panjang secukupnya', function (): void {
    $timeouts = [];
    Http::fake(function (Request $request, array $options) use (&$timeouts) {
        $timeouts[] = $options['timeout'] ?? null;

        return Http::response(['error_messages' => [str_repeat('x', 600), ['bukan teks']]], 400);
    });
    config(['payment.doku.timeout' => 7]);

    expect(fn () => app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this)))->toThrow(PaymentUnavailable::class);

    expect($timeouts)->toBe([7])
        ->and(PaymentLog::query()->sole()->response)->toBe(['error_messages' => [str_repeat('x', 500)]]);
});

it('tidak menampilkan secret key di dump kredensial', function (): void {
    $credentials = app(DokuAccounts::class)->forHotel($this->hotel->id);

    expect(print_r($credentials, true))->toContain(DOKU_TEST_CLIENT_ID)->not->toContain(DOKU_TEST_SECRET);
});

it('membawa tamu dari checkout ke halaman bayar Doku', function (): void {
    fakeDokuCheckout();

    $this->actingAs($this->member, 'member')->post('http://satu.dominicgroups.test/checkout', [
        'room' => $this->room->id, 'check_in' => $this->checkIn->toDateString(), 'nights' => 2, 'guests' => 2, 'rooms' => 1,
        'extrabeds' => 0, 'guest_name' => 'Siti Aminah', 'phone' => '0812 3456 7890', 'pickup_point' => '', 'special_request' => '',
        'expected_amount' => 650_000,
    ])->assertRedirect('https://sandbox.doku.com/checkout-link-v2/token-halaman-1');

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Pending);
});

it('di produksi memakai akun Doku hotel dari database, lalu mencatat akun itu di tagihan', function (): void {
    $this->app['env'] = 'production';
    config(['payment.doku.base_url' => 'https://api.doku.com']);
    fakeDokuCheckout('api.doku.com');
    $gateway = app(DokuGateway::class);

    expect($gateway->isConfigured($this->hotel->id))->toBeFalse();

    $account = ['gateway' => GatewayCode::Doku, 'fee' => 0, 'due_minutes' => 30];
    PaymentAccount::query()->create($account + ['hotel_id' => null, 'client_id' => 'MCH-GRUP', 'secret_key' => 'rahasia-grup']);
    PaymentAccount::query()->create($account + ['hotel_id' => $this->hotel->id, 'client_id' => 'MCH-NONAKTIF', 'secret_key' => 'rahasia-lain', 'is_active' => false]);
    $own = PaymentAccount::query()->create($account + ['hotel_id' => $this->hotel->id, 'client_id' => 'MCH-HOTEL', 'secret_key' => 'rahasia-hotel']);

    expect($gateway->isConfigured($this->hotel->id))->toBeTrue();

    $payment = app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this));

    expect($payment->fresh()?->payment_account_id)->toBe($own->id);
    Http::assertSent(function (Request $request): bool {
        $requestId = $request->header('Request-Id')[0] ?? '';
        $timestamp = $request->header('Request-Timestamp')[0] ?? '';

        return $request->url() === 'https://api.doku.com/checkout/v1/payment'
            && $request->header('Client-Id') === ['MCH-HOTEL']
            && $request->header('Signature') === [DokuSignature::make('MCH-HOTEL', $requestId, $timestamp, '/checkout/v1/payment', $request->body(), 'rahasia-hotel')];
    });
});

it('di produksi membuat tagihan untuk hotel yang hanya punya akun khusus', function (): void {
    $this->app['env'] = 'production';
    config(['payment.doku.base_url' => 'https://api.doku.com']);
    fakeDokuCheckout('api.doku.com');
    $own = PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => $this->hotel->id, 'client_id' => 'MCH-HOTEL',
        'secret_key' => 'rahasia-hotel', 'fee' => 0, 'due_minutes' => 30]);

    $payment = app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this));

    expect($payment->payment_account_id)->toBe($own->id)
        ->and(app(DokuGateway::class)->isConfigured(Hotel::factory()->create()->id))->toBeFalse();
});

it('di luar produksi hanya memakai kredensial sandbox dari .env, tidak pernah akun database atau API produksi', function (): void {
    PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => null, 'client_id' => 'MCH-PRODUKSI', 'secret_key' => 'rahasia-produksi',
        'fee' => 0, 'due_minutes' => 30]);
    $accounts = app(DokuAccounts::class);
    $payment = pendingDokuPayment($this->room);

    expect($accounts->forHotel($this->hotel->id))
        ->clientId->toBe(DOKU_TEST_CLIENT_ID)
        ->secretKey->toBe(DOKU_TEST_SECRET)
        ->accountId->toBeNull()
        ->and($accounts->forPayment($payment)?->clientId)->toBe(DOKU_TEST_CLIENT_ID)
        ->and($accounts->forClientId(DOKU_TEST_CLIENT_ID)?->secretKey)->toBe(DOKU_TEST_SECRET)
        ->and($accounts->forClientId('MCH-PRODUKSI'))->toBeNull()
        ->and($accounts->forClientId(''))->toBeNull();

    config(['payment.doku.base_url' => 'https://API.doku.com/']);
    expect($accounts->forHotel($this->hotel->id))->toBeNull()
        ->and($accounts->forPayment($payment))->toBeNull()
        ->and($accounts->forClientId(DOKU_TEST_CLIENT_ID))->toBeNull()
        ->and(app(DokuGateway::class)->isConfigured($this->hotel->id))->toBeFalse();

    config(['payment.doku.base_url' => 'https://api-sandbox.doku.com', 'payment.doku.secret_key' => '']);
    expect($accounts->forHotel($this->hotel->id))->toBeNull();

    config(['payment.doku.secret_key' => DOKU_TEST_SECRET, 'payment.doku.client_id' => null]);
    expect($accounts->forHotel($this->hotel->id))->toBeNull();
});

it('di produksi memeriksa tagihan dengan akun pembuatnya, atau akun aktif hotel untuk tagihan sistem lama', function (): void {
    $this->app['env'] = 'production';
    $account = ['gateway' => GatewayCode::Doku, 'fee' => 0, 'due_minutes' => 30];
    $retired = PaymentAccount::query()->create($account + ['hotel_id' => null, 'client_id' => 'MCH-LAMA', 'secret_key' => 'rahasia-lama', 'is_active' => false]);
    $current = PaymentAccount::query()->create($account + ['hotel_id' => $this->hotel->id, 'client_id' => 'MCH-BARU', 'secret_key' => 'rahasia-baru']);
    $accounts = app(DokuAccounts::class);

    $created = pendingDokuPayment($this->room);
    $created->forceFill(['payment_account_id' => $retired->id])->save();
    $imported = pendingDokuPayment($this->room);

    expect($accounts->forPayment($created))
        ->clientId->toBe('MCH-LAMA')
        ->secretKey->toBe('rahasia-lama')
        ->accountId->toBe($retired->id)
        ->and($accounts->forPayment($imported)?->clientId)->toBe('MCH-BARU')
        // Notifikasi untuk akun yang sudah dinonaktifkan tetap dikenali.
        ->and($accounts->forClientId('MCH-LAMA')?->accountId)->toBe($retired->id)
        ->and($accounts->forClientId('MCH-BARU')?->secretKey)->toBe('rahasia-baru')
        ->and($accounts->forClientId('MCH-LAIN'))->toBeNull();

    $current->update(['is_active' => false]);
    expect($accounts->forPayment($imported))->toBeNull()
        ->and($accounts->forHotel($this->hotel->id))->toBeNull();
});

it('menandai booking gagal bila Doku menolak tagihan, lalu mencatat alasannya', function (): void {
    Http::fake(['api-sandbox.doku.com/*' => Http::response(['error_messages' => ['order.invoice_number must be filled']], 400)]);

    expect(fn () => app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this)))
        ->toThrow(PaymentUnavailable::class, 'Doku tidak membuat halaman bayar (HTTP 400).');

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Failed)
        ->and(Payment::query()->sole()->status)->toBe(PaymentStatus::Failed)
        ->and(PaymentLog::query()->sole())
        ->http_status->toBe(400)
        ->response->toBe(['error_messages' => ['order.invoice_number must be filled']]);
});

it('menandai booking gagal bila Doku tidak bisa dihubungi', function (): void {
    Http::fake(['api-sandbox.doku.com/*' => fn () => throw new ConnectionException('Waktu habis')]);

    expect(fn () => app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this)))
        ->toThrow(PaymentUnavailable::class, 'Doku tidak dapat dihubungi.');

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Failed)
        ->and(PaymentLog::query()->sole())
        ->type->toBe(PaymentLogType::Create)
        ->http_status->toBeNull()
        ->response->toBeNull()
        ->request->toHaveKey('order');
});

it('menandai booking gagal bila jawaban Doku tidak memuat halaman bayar yang aman', function (array $answer): void {
    Http::fake(['api-sandbox.doku.com/*' => Http::response($answer)]);

    expect(fn () => app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this)))
        ->toThrow(PaymentUnavailable::class, 'Doku tidak membuat halaman bayar (HTTP 200).');

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Failed);
})->with([
    'tanpa alamat' => [['message' => ['SUCCESS'], 'response' => ['payment' => []]]],
    'bukan https' => [['message' => ['SUCCESS'], 'response' => ['payment' => ['url' => 'http://sandbox.doku.com/checkout-link-v2/x']]]],
    'bukan teks' => [['message' => ['SUCCESS'], 'response' => ['payment' => ['url' => ['https://sandbox.doku.com/x']]]]],
]);

it('menolak checkout tanpa membuat booking bila kredensial Doku belum diisi', function (): void {
    config(['payment.doku.client_id' => '']);

    expect(fn () => app(PlaceBooking::class)->place($this->member, dokuBookingRequest($this)))->toThrow(PaymentUnavailable::class);

    expect(Booking::query()->count())->toBe(0);
    Http::assertNothingSent();
});
