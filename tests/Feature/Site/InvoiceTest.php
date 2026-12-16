<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingNotifier;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\PickupPoint;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Booking\Quoter;
use App\Domain\Booking\SettleBooking;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    Notification::fake();
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'name' => 'Hotel Satu', 'code' => 'DM', 'address' => 'Jl. Pemuda 12, Semarang', 'phone' => '024 123456',
        'email' => 'info@hotel.test', 'reservation_email' => 'reservasi@hotel.test', 'offers_pickup' => true,
    ]);
    $this->checkIn = CarbonImmutable::today()->addDays(10);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);
    ratesFrom($this->room, $this->checkIn, [300_000, 350_000]);
    $this->member = Member::factory()->create(['email' => 'tamu@example.test']);
    $this->base = 'http://satu.dominicgroups.test';
    $this->app->instance('request', Request::create($this->base.'/'));
});

/**
 * Booking lunas lewat alur checkout yang sebenarnya: dua malam dengan harga berbeda, kode promo, dan biaya admin.
 */
function paidBooking(object $test): Booking
{
    PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'client_id' => 'id-uji', 'secret_key' => 'rahasia-uji', 'fee' => 4_500, 'due_minutes' => 30]);
    promoCode();
    $stay = new Stay($test->checkIn, 2, 1, 2);
    $payment = app(PlaceBooking::class)->place($test->member, new BookingRequest(
        hotel: $test->hotel, room: $test->room, stay: $stay, extrabeds: 0, pickupPoint: PickupPoint::Station,
        specialRequest: 'Kamar bebas rokok', guestName: 'Siti Aminah', guestPhone: '0812 3456 7890',
        expectedAmount: app(Quoter::class)->quote($test->room, $stay, 0, $test->member, 'HEMAT50')->amountDue(), promoCode: 'HEMAT50',
    ));
    app(SettleBooking::class)->paid($payment, $payment->amount, 'VIRTUAL_ACCOUNT_BCA');

    return $payment->booking->refresh();
}

function invoicePath(Booking $booking): string
{
    return URL::signedRoute('invoices.show', ['code' => $booking->code], absolute: false);
}

it('mengunduh invoice PDF booking lunas lewat tautan bertanda tangan, tanpa perlu masuk', function (): void {
    $booking = paidBooking($this);
    $url = app(BookingNotifier::class)->invoiceUrl($booking);

    expect($url)->toStartWith($this->base.'/invoices/'.$booking->code.'?signature=');

    $response = $this->get($url);

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename=invoice-'.$booking->code.'.pdf');
    expect($response->getContent())->toStartWith('%PDF-')
        // Huruf ditanam sebagian saja; DejaVu Sans utuh membuat invoice sekitar 850 KB.
        ->and(strlen((string) $response->getContent()))->toBeLessThan(100_000);
});

it('menolak alamat invoice tanpa tanda tangan atau yang diubah', function (): void {
    $booking = paidBooking($this);
    $other = bookNights($this->room, [$this->checkIn->addDays(5)->toDateString()], 1, BookingStatus::Paid, member: $this->member);

    $this->get($this->base.'/invoices/'.$booking->code)->assertForbidden();
    $this->get($this->base.invoicePath($booking).'0')->assertForbidden();
    // Tanda tangan sebuah booking tidak membuka invoice booking lain.
    $this->get($this->base.'/invoices/'.$other->code.'?signature='.str(invoicePath($booking))->after('signature='))->assertForbidden();
});

it('hanya membuka invoice booking lunas di situs hotel booking itu', function (): void {
    $booking = paidBooking($this);
    $pending = bookNights($this->room, [$this->checkIn->addDays(5)->toDateString()], 1, BookingStatus::Pending, member: $this->member);
    Hotel::factory()->withDomain('dua.dominicgroups.test')->create(['code' => 'DUA']);

    $this->get($this->base.invoicePath($pending))->assertNotFound();
    $this->get('http://dua.dominicgroups.test'.invoicePath($booking))->assertNotFound();
    $this->get('http://dominicgroups.test'.invoicePath($booking))->assertNotFound();
});

it('mengisi invoice dengan data hotel, tamu, harga per malam, potongan, dan biaya admin', function (): void {
    $booking = paidBooking($this);
    $invoice = null;
    View::composer('booking.invoice', function (Illuminate\View\View $view) use (&$invoice): void {
        $invoice ??= $view->getData();
    });

    $this->get($this->base.invoicePath($booking))->assertOk();

    $html = view('booking.invoice', $invoice)->render();
    $night = fn (int $offset): string => 'Deluxe Twin, malam '.$this->checkIn->addDays($offset)->translatedFormat('D, j M Y');
    expect($html)->toContain('<title>Invoice '.$booking->code.'</title>')
        ->toContain('Hotel Satu')
        ->toContain('Jl. Pemuda 12, Semarang')
        ->toContain('info@hotel.test')
        ->toContain('Nomor invoice: <strong>'.$booking->code.'</strong>')
        ->toContain('Dibayar: '.$booking->paid_at?->translatedFormat('j F Y, H:i'))
        // Kode kanal Doku yang tersimpan ditampilkan dengan nama yang mudah dibaca.
        ->toContain('Metode bayar: Virtual Account BCA')
        ->not->toContain('VIRTUAL_ACCOUNT_BCA')
        ->toContain('Siti Aminah')
        ->toContain('tamu@example.test')
        ->toContain('Check-in: '.$this->checkIn->translatedFormat('l, j F Y'))
        ->toContain('2 malam · 2 tamu')
        ->toContain('Penjemputan: Stasiun kereta')
        ->toContain('Kamar bebas rokok')
        // Alamat staf reservasi internal, tidak dicetak di invoice tamu.
        ->not->toContain('reservasi@hotel.test');
    expect(preg_replace('/\s+/', ' ', strip_tags($html)))->toContain($night(0).' 1 Rp300.000 Rp300.000')
        ->toContain($night(1).' 1 Rp350.000 Rp350.000')
        ->toContain('Potongan kode HEMAT50 – Rp50.000')
        ->toContain('Biaya admin Rp4.500')
        ->toContain('Total dibayar Rp604.500');
});

it('menulis metode bayar dengan nama yang mudah dibaca dalam bahasa invoice, dan kode baru apa adanya', function (): void {
    $booking = paidBooking($this);
    $invoice = null;
    View::composer('booking.invoice', function (Illuminate\View\View $view) use (&$invoice): void {
        $invoice ??= $view->getData();
    });

    $this->get($this->base.invoicePath($booking))->assertOk();

    app()->setLocale('en');
    expect(view('booking.invoice', $invoice)->render())->toContain('Payment method: BCA Virtual Account');

    app()->setLocale('id');
    $invoice['payment']->method = 'QRIS_DOKU';
    expect(view('booking.invoice', $invoice)->render())->toContain('Metode bayar: QRIS (Doku)');

    $invoice['payment']->method = 'KANAL_BARU_DOKU';
    expect(view('booking.invoice', $invoice)->render())->toContain('Metode bayar: KANAL_BARU_DOKU');
});

it('menautkan invoice dari halaman booking hanya bila booking sudah lunas', function (): void {
    $booking = paidBooking($this);
    $pending = bookNights($this->room, [$this->checkIn->addDays(5)->toDateString()], 1, BookingStatus::Pending, member: $this->member);

    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$booking->code)
        ->assertOk()
        ->assertSee('Unduh invoice (PDF)')
        ->assertSee('href="'.$this->base.'/invoices/'.$booking->code.'?signature=', false);
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$pending->code)
        ->assertOk()
        ->assertDontSee('Unduh invoice');
});

it('memakai folder di dalam storage untuk berkas sementara dan cache huruf dompdf, lalu membuatnya otomatis bila belum ada', function (): void {
    expect((string) config('dompdf.options.temp_dir'))->toStartWith(storage_path())
        ->and((string) config('dompdf.options.font_dir'))->toStartWith(storage_path())
        ->and((string) config('dompdf.options.font_cache'))->toStartWith(storage_path());

    $sandbox = storage_path('framework/testing/dompdf-'.uniqid());
    $tempDir = $sandbox.'/tmp';
    $fontsDir = $sandbox.'/fonts';

    config([
        'dompdf.options.temp_dir' => $tempDir,
        'dompdf.options.font_dir' => $fontsDir,
        'dompdf.options.font_cache' => $fontsDir,
    ]);

    try {
        $booking = paidBooking($this);
        $response = $this->get($this->base.invoicePath($booking));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        expect($response->getContent())->toStartWith('%PDF-')
            ->and(strlen((string) $response->getContent()))->toBeLessThan(100_000)
            ->and(is_dir($tempDir))->toBeTrue()
            ->and(is_dir($fontsDir))->toBeTrue();
    } finally {
        File::deleteDirectory($sandbox);
    }
});
