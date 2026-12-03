<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingEvent;
use App\Domain\Booking\BookingHistory;
use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Payment\Doku\DokuSignature;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentLog;
use App\Domain\Payment\PaymentLogType;
use App\Domain\Payment\PaymentStatus;
use App\Notifications\BookingConfirmed;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/*
 * Notifikasi pembayaran dari Doku (POST /payments/doku/notification): tanda tangan, pelunasan sekali, dan pembayaran
 * yang tidak melunasi booking.
 */

beforeEach(function (): void {
    $this->freezeSecond();
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['code' => 'DM']);
    $this->room = roomFor($this->hotel);
    $this->payment = pendingDokuPayment($this->room, 650_000);
    useDokuSandbox();
    Notification::fake();
});

/**
 * Isi notifikasi Doku untuk sebuah tagihan, sebagai JSON persis yang ditandatangani.
 */
function dokuNotificationJson(Payment $payment, int|string|null $amount = null, string $status = 'SUCCESS'): string
{
    return (string) json_encode(dokuStatusBody((string) $payment->invoice_number, $amount ?? $payment->amount, $status));
}

/**
 * @return list<string>
 */
function bookingEvents(Payment $payment): array
{
    return Activity::query()->inLog(BookingHistory::LOG)->where('subject_id', $payment->booking_id)->oldest('id')->pluck('event')->all();
}

it('melunasi booking dari notifikasi bertanda tangan, sekali saja walau notifikasinya dikirim ulang', function (): void {
    $body = dokuNotificationJson($this->payment);

    postDokuNotification($body)->assertOk()->assertSeeText('OK');
    postDokuNotification($body)->assertOk();

    $payment = $this->payment->fresh();
    expect($payment)
        ->status->toBe(PaymentStatus::Paid)
        ->paid_amount->toBe(650_000)
        ->method->toBe('VIRTUAL_ACCOUNT_BCA')
        ->paid_at->not->toBeNull()
        ->and(Booking::query()->findOrFail($this->payment->booking_id)->status)->toBe(BookingStatus::Paid)
        ->and(bookingEvents($this->payment))->toBe([BookingEvent::Paid->value]);
    Notification::assertSentTimes(BookingConfirmed::class, 1);

    // Setiap notifikasi dicatat tanpa data tamu.
    $logs = PaymentLog::query()->where('type', PaymentLogType::Notification)->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->first())
        ->payment_id->toBe($this->payment->id)
        ->http_status->toBe(200)
        ->response->toBeNull()
        ->request->toBe([
            'order' => ['invoice_number' => $this->payment->invoice_number, 'amount' => 650_000],
            'transaction' => ['status' => 'SUCCESS', 'date' => '2026-11-26T03:00:00Z', 'original_request_id' => 'a1b2c3'],
            'channel' => ['id' => 'VIRTUAL_ACCOUNT_BCA'],
            'service' => ['id' => 'VIRTUAL_ACCOUNT'],
            'acquirer' => ['id' => 'BCA'],
        ]);
});

it('menerima notifikasi di host mana pun, tanpa sesi dan token CSRF', function (): void {
    postDokuNotification(dokuNotificationJson($this->payment), url: 'https://host-lain.test/payments/doku/notification')
        ->assertOk()
        ->assertCookieMissing((string) config('session.cookie'))
        ->assertCookieMissing('XSRF-TOKEN');

    expect($this->payment->fresh()?->status)->toBe(PaymentStatus::Paid);
});

it('menerima nominal berupa teks dari Doku', function (): void {
    postDokuNotification(dokuNotificationJson($this->payment, '650000.00'))->assertOk();

    expect($this->payment->fresh()?->status)->toBe(PaymentStatus::Paid);
});

it('menolak notifikasi yang tanda tangan atau Client-Id-nya tidak cocok, tanpa mencatat atau mengubah apa pun', function (Closure $headers): void {
    Log::spy();
    $body = dokuNotificationJson($this->payment);

    postDokuNotification($body, $headers($body))->assertUnauthorized();

    expect($this->payment->fresh()?->status)->toBe(PaymentStatus::Pending)
        ->and(PaymentLog::query()->count())->toBe(0);
    Log::shouldHaveReceived('warning')->with('Notifikasi Doku ditolak: Client-Id atau tanda tangannya tidak cocok.')->once();
})->with([
    'tanpa header' => fn (string $body): array => [],
    'Client-Id lain' => fn (string $body): array => dokuSignedHeaders($body, clientId: 'MCH-LAIN'),
    'secret key lain' => fn (string $body): array => dokuSignedHeaders($body, secret: 'rahasia-lain'),
    'isi diubah' => fn (string $body): array => dokuSignedHeaders(str_replace('650000', '1', $body)),
    'path lain' => fn (string $body): array => dokuSignedHeaders($body, target: '/payments/notifications'),
    'tanda tangan kosong' => fn (string $body): array => ['Signature' => ''] + dokuSignedHeaders($body),
]);

/**
 * Header notifikasi yang ditandatangani dengan nilai tertentu, untuk menguji penolakan.
 *
 * @return array<string, string>
 */
function dokuSignedHeaders(string $body, string $clientId = DOKU_TEST_CLIENT_ID, string $secret = DOKU_TEST_SECRET, string $target = '/payments/doku/notification'): array
{
    $requestId = 'notifikasi-1';
    $timestamp = now('UTC')->format('Y-m-d\TH:i:s\Z');

    return [
        'Client-Id' => $clientId,
        'Request-Id' => $requestId,
        'Request-Timestamp' => $timestamp,
        'Signature' => DokuSignature::make($clientId, $requestId, $timestamp, $target, $body, $secret),
    ];
}

it('menolak notifikasi bertanda tangan yang isinya bukan JSON', function (): void {
    postDokuNotification('bukan json')->assertStatus(400);

    expect(PaymentLog::query()->count())->toBe(0);
});

it('mencatat notifikasi untuk tagihan yang tidak dikenal, lalu menjawab 200 supaya Doku berhenti mengirim', function (): void {
    Log::spy();
    $body = (string) json_encode(dokuStatusBody('DM-TIDAKADA', 650_000));

    postDokuNotification($body)->assertOk();

    expect(PaymentLog::query()->sole())
        ->payment_id->toBeNull()
        ->type->toBe(PaymentLogType::Notification)
        ->and($this->payment->fresh()?->status)->toBe(PaymentStatus::Pending);
    Log::shouldHaveReceived('warning')->with('Notifikasi Doku untuk tagihan yang tidak dikenal.', ['invoice' => 'DM-TIDAKADA'])->once();
});

it('tidak mengubah apa pun untuk notifikasi selain SUCCESS, karena tamu masih bisa mencoba lagi', function (string $status): void {
    postDokuNotification(dokuNotificationJson($this->payment, status: $status))->assertOk();

    expect($this->payment->fresh())
        ->status->toBe(PaymentStatus::Pending)
        ->paid_amount->toBeNull()
        ->and(bookingEvents($this->payment))->toBe([])
        ->and(PaymentLog::query()->sole()->payment_id)->toBe($this->payment->id);
})->with(['FAILED', 'PENDING', 'EXPIRED', 'success ']);

it('tidak melunasi pembayaran dengan nominal yang tidak bisa dibaca', function (mixed $amount): void {
    $body = dokuStatusBody((string) $this->payment->invoice_number, 0);
    $body['order']['amount'] = $amount;

    postDokuNotification((string) json_encode($body))->assertOk();

    expect($this->payment->fresh())
        ->status->toBe(PaymentStatus::Pending)
        ->paid_amount->toBeNull();
})->with([['650000.50'], ['enam ratus'], [null], [0], [-650000], [[650000]]]);

it('mengabaikan notifikasi untuk nomor tagihan pembayaran tiruan', function (): void {
    $this->payment->forceFill(['gateway' => GatewayCode::Fake])->save();

    postDokuNotification(dokuNotificationJson($this->payment))->assertOk();

    expect($this->payment->fresh()?->status)->toBe(PaymentStatus::Pending)
        ->and(PaymentLog::query()->sole()->payment_id)->toBeNull();
});

it('memotong nama kanal yang terlalu panjang untuk kolom metode', function (): void {
    $body = dokuStatusBody((string) $this->payment->invoice_number, 650_000);
    $body['channel']['id'] = str_repeat('K', 60);

    postDokuNotification((string) json_encode($body))->assertOk();

    expect($this->payment->fresh()?->method)->toBe(str_repeat('K', 50));
});

it('menyimpan metode kosong bila Doku tidak menyebut kanalnya', function (): void {
    $body = dokuStatusBody((string) $this->payment->invoice_number, 650_000);
    $body['channel']['id'] = '';

    postDokuNotification((string) json_encode($body))->assertOk();

    expect($this->payment->fresh())
        ->status->toBe(PaymentStatus::Paid)
        ->method->toBeNull();
});

it('tidak mencatat apa pun untuk tagihan lama yang sudah lunas tanpa nominal dari Doku', function (): void {
    // Tagihan lunas hasil impor tidak menyimpan nominal dan waktu dari Doku.
    $this->payment->forceFill(['status' => PaymentStatus::Paid])->save();
    Booking::query()->whereKey($this->payment->booking_id)->update(['status' => BookingStatus::Paid]);

    postDokuNotification(dokuNotificationJson($this->payment))->assertOk();

    expect($this->payment->fresh())
        ->paid_amount->toBeNull()
        ->method->toBeNull()
        ->paid_at->toBeNull()
        ->and(bookingEvents($this->payment))->toBe([]);
});

it('menerima notifikasi di alamat lama yang diduga terdaftar di Back Office, dengan tanda tangan untuk alamat itu', function (): void {
    $body = dokuNotificationJson($this->payment);
    $legacy = 'http://localhost/api/cek-payment-auto';

    // Tanda tangan untuk alamat baru tidak berlaku di alamat lama.
    postDokuNotification($body, dokuSignedHeaders($body), $legacy)->assertUnauthorized();
    postDokuNotification($body, dokuSignedHeaders($body, target: '/api/cek-payment-auto'), $legacy)
        ->assertOk()
        ->assertCookieMissing((string) config('session.cookie'));

    expect($this->payment->fresh()?->status)->toBe(PaymentStatus::Paid);
});

it('menjawab 410 untuk pemicu rekonsiliasi lama dari alamat publik', function (): void {
    $this->get('http://localhost/cek-payment')->assertStatus(410);
    $this->get('http://satu.dominicgroups.test/cek-payment')->assertStatus(410);

    expect(PaymentLog::query()->count())->toBe(0);
});

it('mencatat pembayaran dengan nominal berbeda tanpa melunasi booking', function (): void {
    postDokuNotification(dokuNotificationJson($this->payment, 600_000))->assertOk();

    expect($this->payment->fresh())
        ->status->toBe(PaymentStatus::Pending)
        ->paid_amount->toBe(600_000)
        ->method->toBe('VIRTUAL_ACCOUNT_BCA')
        ->and(Booking::query()->findOrFail($this->payment->booking_id)->status)->toBe(BookingStatus::Pending)
        ->and(bookingEvents($this->payment))->toBe([BookingEvent::PaymentUnsettled->value]);
    Notification::assertNothingSent();
});

it('mencatat pembayaran yang datang setelah booking kedaluwarsa, sekali, tanpa menghidupkan bookingnya lagi', function (): void {
    // Saat booking kedaluwarsa, Doku belum mencatat pembayarannya.
    Http::fake(['api-sandbox.doku.com/orders/v1/status/*' => Http::response(dokuStatusBody((string) $this->payment->invoice_number, 650_000, 'PENDING'))]);
    $this->travel(21)->minutes();
    $this->artisan('bookings:expire')->expectsOutputToContain('Booking kedaluwarsa: 1')->assertSuccessful();
    $body = dokuNotificationJson($this->payment);

    postDokuNotification($body)->assertOk();
    $this->travel(1)->minutes();
    postDokuNotification($body)->assertOk();

    $payment = $this->payment->fresh();
    expect($payment)
        ->status->toBe(PaymentStatus::Expired)
        ->paid_amount->toBe(650_000)
        ->method->toBe('VIRTUAL_ACCOUNT_BCA')
        ->and($payment?->paid_at?->equalTo(now()->subMinute()))->toBeTrue()
        ->and(Booking::query()->findOrFail($this->payment->booking_id)->status)->toBe(BookingStatus::Expired)
        ->and(bookingEvents($this->payment))->toBe([BookingEvent::Expired->value, BookingEvent::PaymentUnsettled->value]);

    $entry = Activity::query()->where('event', BookingEvent::PaymentUnsettled->value)->sole();
    expect($entry->description)->toBe('Pembayaran diterima tanpa melunasi booking')
        ->and($entry->causer_id)->toBeNull()
        ->and($entry->getProperty('invoice_number'))->toBe($this->payment->invoice_number)
        ->and($entry->getProperty('amount'))->toBe(650_000)
        ->and($entry->getProperty('method'))->toBe('VIRTUAL_ACCOUNT_BCA')
        ->and($entry->getProperty('hotel_id'))->toBe($this->hotel->id);
    Notification::assertNotSentTo(Booking::query()->findOrFail($this->payment->booking_id)->member, BookingConfirmed::class);
});

it('tidak mencatat ulang pembayaran untuk tagihan yang sudah lunas', function (): void {
    postDokuNotification(dokuNotificationJson($this->payment))->assertOk();
    postDokuNotification(dokuNotificationJson($this->payment, 600_000))->assertOk();

    expect($this->payment->fresh())
        ->status->toBe(PaymentStatus::Paid)
        ->paid_amount->toBe(650_000)
        ->and(bookingEvents($this->payment))->toBe([BookingEvent::Paid->value]);
});

it('membatasi jumlah notifikasi per menit dari satu alamat', function (): void {
    $body = (string) json_encode(dokuStatusBody('DM-TIDAKADA', 1));

    foreach (range(1, 120) as $attempt) {
        postDokuNotification($body)->assertOk();
    }

    postDokuNotification($body)->assertTooManyRequests();
});

it('memakai alamat notifikasi yang dicatat di runbook', function (): void {
    expect(route('payments.doku.notification', absolute: false))->toBe('/payments/doku/notification');

    $this->get('http://localhost/payments/doku/notification')->assertMethodNotAllowed();
});

it('menerima notifikasi selama mode pemeliharaan, sementara halaman situs dijawab 503', function (string $path): void {
    // Penanda pemeliharaan disimpan di cache array, bukan di berkas storage/framework/down milik situs lokal.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app()->maintenanceMode()->activate([]);
    $body = dokuNotificationJson($this->payment);

    $this->get('http://satu.dominicgroups.test/')->assertServiceUnavailable();
    postDokuNotification('{}', [], 'http://localhost'.$path)->assertUnauthorized();
    postDokuNotification($body, dokuSignedHeaders($body, target: $path), 'http://localhost'.$path)->assertOk();

    expect($this->payment->fresh()?->status)->toBe(PaymentStatus::Paid);
})->with(['alamat baru' => '/payments/doku/notification', 'alamat lama' => '/api/cek-payment-auto']);

it('meloloskan notifikasi lewat halaman pemeliharaan yang dirender lebih dulu oleh artisan down', function (): void {
    // Folder storage sementara, supaya berkas down dan maintenance.php milik situs lokal tidak tersentuh.
    $storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dominic-pemeliharaan-'.Str::random(8);
    File::ensureDirectoryExists($storage.'/framework');
    app()->useStoragePath($storage);

    try {
        $this->artisan('down', ['--render' => 'errors::503', '--secret' => 'rahasia-uji'])->assertSuccessful();

        expect(data_get(json_decode(File::get($storage.'/framework/down'), true), 'except'))
            ->toContain('payments/doku/notification', 'api/cek-payment-auto');

        // public/index.php memuat maintenance.php sebelum Laravel. Bila berkas itu menyajikan halaman pemeliharaan,
        // prosesnya berhenti di sana; bila meloloskan request, baris sesudahnya ikut berjalan.
        $request = static fn (string $uri): string => Process::run([
            PHP_BINARY,
            '-r',
            sprintf(
                '$_SERVER["REQUEST_URI"] = %s; $_SERVER["HTTP_ACCEPT"] = "text/html"; require %s; echo "DITERUSKAN";',
                var_export($uri, true),
                var_export($storage.'/framework/maintenance.php', true),
            ),
        ])->output();

        expect($request('/payments/doku/notification'))->toContain('DITERUSKAN')->not->toContain('Sedang dalam pemeliharaan')
            ->and($request('/api/cek-payment-auto'))->toContain('DITERUSKAN')->not->toContain('Sedang dalam pemeliharaan')
            ->and($request('/'))->toContain('Sedang dalam pemeliharaan')->not->toContain('DITERUSKAN')
            ->and($request('/admin/login'))->toContain('Sedang dalam pemeliharaan')->not->toContain('DITERUSKAN')
            // Rute kesehatan /up selalu dikecualikan Laravel (withRouting health), jadi tetap menjawab 200 selama pemeliharaan.
            ->and($request('/up'))->toContain('DITERUSKAN');
    } finally {
        $this->artisan('up')->run();
        File::deleteDirectory($storage);
    }
});
