<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Payment\Doku\DokuPayments;
use App\Domain\Payment\Doku\DokuSignature;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentLog;
use App\Domain\Payment\PaymentLogType;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Payment\PaymentUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/*
 * Cek status Doku (GET /orders/v1/status/{invoice}): rekonsiliasi terjadwal untuk notifikasi yang tidak sampai, dan
 * pemeriksaan terakhir sebelum booking kedaluwarsa.
 */

beforeEach(function (): void {
    $this->freezeSecond();
    $this->hotel = Hotel::factory()->create(['code' => 'DM']);
    $this->room = roomFor($this->hotel);
    useDokuSandbox();
    Notification::fake();
});

/**
 * Jawaban cek status Doku per nomor tagihan; tagihan yang tidak disebut dijawab 404.
 *
 * @param  array<string, array<string, mixed>>  $answers
 */
function fakeDokuStatuses(array $answers): void
{
    Http::fake(['api-sandbox.doku.com/orders/v1/status/*' => function (Request $request) use ($answers) {
        $invoice = rawurldecode(basename((string) parse_url($request->url(), PHP_URL_PATH)));

        return isset($answers[$invoice])
            ? Http::response($answers[$invoice])
            : Http::response(['error' => ['code' => 'invoice_not_found', 'message' => 'Invoice not found', 'type' => 'invalid_request_error']], 404);
    }]);
}

/**
 * @return list<string>
 */
function checkedInvoices(): array
{
    return Http::recorded()->map(fn (array $pair): string => basename((string) parse_url($pair[0]->url(), PHP_URL_PATH)))->values()->all();
}

it('menanyakan status dengan permintaan GET bertanda tangan tanpa Digest, lalu melunasi booking yang sudah dibayar', function (): void {
    $payment = pendingDokuPayment($this->room, 650_000);
    fakeDokuStatuses([(string) $payment->invoice_number => dokuStatusBody((string) $payment->invoice_number, '650000')]);

    expect(app(DokuPayments::class)->check($payment))->toBeTrue();

    expect($payment->fresh())
        ->status->toBe(PaymentStatus::Paid)
        ->paid_amount->toBe(650_000)
        ->method->toBe('VIRTUAL_ACCOUNT_BCA')
        ->and(Booking::query()->findOrFail($payment->booking_id)->status)->toBe(BookingStatus::Paid);

    Http::assertSent(function (Request $request) use ($payment): bool {
        $requestId = $request->header('Request-Id')[0] ?? '';
        $timestamp = $request->header('Request-Timestamp')[0] ?? '';
        $path = '/orders/v1/status/'.$payment->invoice_number;

        return $request->method() === 'GET'
            && $request->url() === 'https://api-sandbox.doku.com'.$path
            && $request->header('Client-Id') === [DOKU_TEST_CLIENT_ID]
            && $request->header('Signature') === [DokuSignature::make(DOKU_TEST_CLIENT_ID, $requestId, $timestamp, $path, null, DOKU_TEST_SECRET)];
    });

    expect(PaymentLog::query()->sole())
        ->type->toBe(PaymentLogType::StatusCheck)
        ->payment_id->toBe($payment->id)
        ->http_status->toBe(200)
        ->request->toBeNull()
        ->response->not->toHaveKey('customer')
        ->response->not->toHaveKey('virtual_account_info');
});

it('tidak memakai jawaban cek status yang gagal, belum lunas, atau untuk tagihan lain', function (Closure $answer, int $httpStatus): void {
    $payment = pendingDokuPayment($this->room, 650_000);
    Http::fake(['api-sandbox.doku.com/*' => Http::response($answer((string) $payment->invoice_number), $httpStatus)]);

    expect(app(DokuPayments::class)->check($payment))->toBeFalse();

    expect($payment->fresh())
        ->status->toBe(PaymentStatus::Pending)
        ->paid_amount->toBeNull()
        ->and(PaymentLog::query()->sole()->http_status)->toBe($httpStatus);
})->with([
    'belum dibayar' => [fn (string $invoice): array => dokuStatusBody($invoice, 650_000, 'PENDING'), 200],
    'gagal, masih bisa dicoba lagi' => [fn (string $invoice): array => dokuStatusBody($invoice, 650_000, 'FAILED'), 200],
    'tagihan lain' => [fn (string $invoice): array => dokuStatusBody('DM-LAIN', 650_000), 200],
    'tidak ditemukan' => [fn (string $invoice): array => ['error' => ['code' => 'invoice_not_found']], 404],
    'galat Doku' => [fn (string $invoice): array => dokuStatusBody($invoice, 650_000), 500],
]);

it('melewati tagihan yang akunnya tidak ada, tanpa memanggil Doku', function (): void {
    Log::spy();
    $payment = pendingDokuPayment($this->room);
    config(['payment.doku.client_id' => '']);
    Http::fake();

    expect(app(DokuPayments::class)->check($payment))->toBeFalse();

    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->with('Cek status Doku dilewati: akun Doku untuk tagihan ini tidak ada.', ['invoice' => $payment->invoice_number])->once();
});

it('memberi tahu pemanggil bila Doku tidak bisa dihubungi', function (): void {
    $payment = pendingDokuPayment($this->room);
    Http::fake(['api-sandbox.doku.com/*' => fn () => throw new ConnectionException('Waktu habis')]);

    expect(fn () => app(DokuPayments::class)->check($payment))->toThrow(PaymentUnavailable::class, 'Doku tidak dapat dihubungi.');

    expect(PaymentLog::query()->sole())->http_status->toBeNull()->response->toBeNull();
});

it('merekonsiliasi tagihan Doku yang masih menunggu setiap lima menit', function (): void {
    $paid = pendingDokuPayment($this->room, 650_000);
    $unpaid = pendingDokuPayment($this->room, 400_000);
    // Baru dibuat: Doku meminta cek status tidak dikirim segera.
    $fresh = pendingDokuPayment($this->room, createdAt: CarbonImmutable::now()->subSeconds(59));
    $justOld = pendingDokuPayment($this->room, 300_000, createdAt: CarbonImmutable::now()->subSeconds(60));
    // Sudah lewat batas bayar: diperiksa bookings:expire, bukan rekonsiliasi.
    $overdue = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now());
    $fake = pendingDokuPayment($this->room);
    $fake->forceFill(['gateway' => GatewayCode::Fake])->save();
    $settled = pendingDokuPayment($this->room);
    $settled->forceFill(['status' => PaymentStatus::Paid])->save();
    $withoutInvoice = pendingDokuPayment($this->room);
    $withoutInvoice->forceFill(['invoice_number' => null])->save();

    fakeDokuStatuses([
        (string) $paid->invoice_number => dokuStatusBody((string) $paid->invoice_number, 650_000),
        (string) $unpaid->invoice_number => dokuStatusBody((string) $unpaid->invoice_number, 400_000, 'PENDING'),
        (string) $justOld->invoice_number => dokuStatusBody((string) $justOld->invoice_number, 300_000),
    ]);

    $this->artisan('payments:reconcile')->expectsOutputToContain('Booking lunas lewat cek status: 2')->assertSuccessful();

    expect(checkedInvoices())->toBe([$paid->invoice_number, $unpaid->invoice_number, $justOld->invoice_number])
        ->and($paid->fresh()?->status)->toBe(PaymentStatus::Paid)
        ->and($justOld->fresh()?->status)->toBe(PaymentStatus::Paid)
        ->and($unpaid->fresh()?->status)->toBe(PaymentStatus::Pending)
        ->and($fresh->fresh()?->status)->toBe(PaymentStatus::Pending)
        ->and($overdue->fresh()?->status)->toBe(PaymentStatus::Pending);

    $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'payments:reconcile'));
    expect($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('membatasi rekonsiliasi per jalan, mulai dari tagihan terlama', function (): void {
    $payments = collect(range(1, 3))->map(fn (): Payment => pendingDokuPayment($this->room));
    fakeDokuStatuses([]);

    expect(app(DokuPayments::class)->reconcilePending(limit: 2))->toBe(0)
        ->and(checkedInvoices())->toBe([$payments[0]->invoice_number, $payments[1]->invoice_number]);
});

it('menghentikan rekonsiliasi pada gangguan pertama, supaya Doku yang mati tidak menahan jadwal', function (): void {
    Log::spy();
    $first = pendingDokuPayment($this->room);
    pendingDokuPayment($this->room);
    Http::fake(['api-sandbox.doku.com/*' => fn () => throw new ConnectionException('Waktu habis')]);

    $this->artisan('payments:reconcile')->expectsOutputToContain('Booking lunas lewat cek status: 0')->assertSuccessful();

    expect(PaymentLog::query()->count())->toBe(1);
    Log::shouldHaveReceived('warning')->with('Cek status Doku dihentikan.', ['invoice' => $first->invoice_number, 'reason' => 'Doku tidak dapat dihubungi.'])->once();
});

it('menanyakan status sekali lagi sebelum booking kedaluwarsa, supaya pembayaran menit terakhir tidak hilang', function (): void {
    $paidLate = pendingDokuPayment($this->room, 650_000, expiresAt: CarbonImmutable::now()->subMinute());
    $unpaid = pendingDokuPayment($this->room, 400_000, expiresAt: CarbonImmutable::now()->subMinutes(2));
    $notYet = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->addMinute());
    $atDeadline = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now());
    $fake = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->subMinute());
    $fake->forceFill(['gateway' => GatewayCode::Fake])->save();
    fakeDokuStatuses([
        (string) $paidLate->invoice_number => dokuStatusBody((string) $paidLate->invoice_number, 650_000),
        (string) $unpaid->invoice_number => dokuStatusBody((string) $unpaid->invoice_number, 400_000, 'PENDING'),
    ]);

    $this->artisan('bookings:expire')
        ->expectsOutputToContain('Booking lunas lewat cek status: 1')
        ->expectsOutputToContain('Booking kedaluwarsa: 3')
        ->assertSuccessful();

    // Batas bayar terbaru lebih dulu, termasuk yang tepat sekarang; tagihan tiruan dan yang belum lewat batas bayar
    // tidak ditanyakan.
    expect(checkedInvoices())->toBe([$atDeadline->invoice_number, $paidLate->invoice_number, $unpaid->invoice_number])
        ->and(Booking::query()->findOrFail($atDeadline->booking_id)->status)->toBe(BookingStatus::Expired)
        ->and(Booking::query()->findOrFail($paidLate->booking_id)->status)->toBe(BookingStatus::Paid)
        ->and(Booking::query()->findOrFail($unpaid->booking_id)->status)->toBe(BookingStatus::Expired)
        ->and(Booking::query()->findOrFail($fake->booking_id)->status)->toBe(BookingStatus::Expired)
        ->and(Booking::query()->findOrFail($notYet->booking_id)->status)->toBe(BookingStatus::Pending);
});

it('tidak menanyakan lagi booking yang sudah tidak menunggu walau tagihannya masih menunggu', function (): void {
    $payment = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->subMinute());
    Booking::query()->whereKey($payment->booking_id)->update(['status' => BookingStatus::Cancelled]);
    fakeDokuStatuses([]);

    expect(app(DokuPayments::class)->reconcileOverdue())->toBe(0);

    Http::assertNothingSent();
});

it('tetap mengedaluwarsakan booking walau Doku tidak bisa dihubungi', function (): void {
    $payment = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->subMinute());
    Http::fake(['api-sandbox.doku.com/*' => fn () => throw new ConnectionException('Waktu habis')]);

    $this->artisan('bookings:expire')->expectsOutputToContain('Booking kedaluwarsa: 1')->assertSuccessful();

    expect(Booking::query()->findOrFail($payment->booking_id)->status)->toBe(BookingStatus::Expired);
});

it('membatasi pemeriksaan sebelum kedaluwarsa per jalan, mulai dari batas bayar terbaru', function (): void {
    $older = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->subMinutes(3));
    $newer = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->subMinutes(1));
    pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->subMinutes(5));
    fakeDokuStatuses([]);

    app(DokuPayments::class)->reconcileOverdue(limit: 2);

    expect(checkedInvoices())->toBe([$newer->invoice_number, $older->invoice_number]);
});

it('di produksi menanyakan status dengan akun yang membuat tagihan', function (): void {
    $this->app['env'] = 'production';
    config(['payment.doku.base_url' => 'https://api.doku.com']);
    $account = PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => null, 'client_id' => 'MCH-LAMA',
        'secret_key' => 'rahasia-lama', 'fee' => 0, 'due_minutes' => 30, 'is_active' => false]);
    $payment = pendingDokuPayment($this->room, 650_000);
    $payment->forceFill(['payment_account_id' => $account->id])->save();
    Http::fake(['api.doku.com/orders/v1/status/*' => Http::response(dokuStatusBody((string) $payment->invoice_number, 650_000))]);

    expect(app(DokuPayments::class)->check($payment))->toBeTrue();

    Http::assertSent(fn (Request $request): bool => $request->header('Client-Id') === ['MCH-LAMA']
        && $request->header('Signature') === [DokuSignature::make('MCH-LAMA', $request->header('Request-Id')[0] ?? '',
            $request->header('Request-Timestamp')[0] ?? '', '/orders/v1/status/'.$payment->invoice_number, null, 'rahasia-lama')]);
});
