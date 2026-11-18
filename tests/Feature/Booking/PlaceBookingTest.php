<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\BookingUnavailable;
use App\Domain\Booking\PickupPoint;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Booking\PriceChanged;
use App\Domain\Booking\Quoter;
use App\Domain\Booking\SettleBooking;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Payment\Checkout;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentGateway;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Payment\PaymentUnavailable;
use App\Domain\Payment\UnconfiguredGateway;
use App\Domain\Promotion\BookingDiscountType;
use Carbon\CarbonImmutable;
use Database\Seeders\LoyaltyTierSeeder;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->hotel = Hotel::factory()->create(['code' => 'DM', 'offers_pickup' => true]);
    $this->checkIn = CarbonImmutable::today()->addDays(10);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin', 'capacity' => 2, 'allows_extrabed' => true]);
    ratesFrom($this->room, $this->checkIn, [300_000, 350_000], allotment: 2);
    $this->member = Member::factory()->create(['email' => 'tamu@example.test']);
});

/**
 * Tarif extrabed hotel untuk malam-malam berurutan mulai tanggal tertentu.
 *
 * @param  list<int>  $prices
 */
function extrabedRates(Hotel $hotel, CarbonImmutable $from, array $prices, int $allotment = 3): void
{
    foreach ($prices as $offset => $price) {
        ExtrabedRate::query()->create(['hotel_id' => $hotel->id, 'date' => $from->addDays($offset)->toDateString(), 'price' => $price, 'allotment' => $allotment]);
    }
}

/**
 * Isian checkout yang benar, dengan tagihan sesuai rincian saat ini kecuali disebut lain.
 *
 * @param  array<string, mixed>  $overrides
 */
function bookingRequest(object $test, array $overrides = []): BookingRequest
{
    $stay = $overrides['stay'] ?? new Stay($test->checkIn, 2, 1, 2);
    $extrabeds = $overrides['extrabeds'] ?? 0;

    return new BookingRequest(
        hotel: $test->hotel,
        room: $test->room,
        stay: $stay,
        extrabeds: $extrabeds,
        pickupPoint: $overrides['pickup'] ?? null,
        specialRequest: $overrides['request'] ?? null,
        guestName: 'Siti Aminah',
        guestPhone: '0812 3456 7890',
        expectedAmount: $overrides['expected'] ?? app(Quoter::class)->quote($test->room, $stay, $extrabeds, $test->member, $overrides['promo'] ?? null)->amountDue(),
        promoCode: $overrides['promo'] ?? null,
    );
}

function unitsLeft(object $test, int $rooms = 1): int
{
    return app(AvailabilitySearch::class)->forRoom($test->room, new Stay($test->checkIn, 2, $rooms, 2))->unitsLeft;
}

// Rincian harga

it('menghitung extrabed per malam, bukan harga tanggal check-in sekali', function (): void {
    extrabedRates($this->hotel, $this->checkIn, [75_000, 90_000]);

    $quote = app(Quoter::class)->quote($this->room, new Stay($this->checkIn, 2, 1, 2), 2);

    // Sistem lama menagih 2 × 75.000 = 150.000.
    expect($quote->problem())->toBeNull()
        ->and($quote->extrabedTotal())->toBe(330_000)
        ->and($quote->roomSubtotal())->toBe(650_000)
        ->and($quote->total())->toBe(980_000)
        ->and($quote->amountDue())->toBe(980_000);
});

it('mengurangi sisa extrabed dengan booking yang masa menginapnya mencakup malam itu', function (): void {
    extrabedRates($this->hotel, $this->checkIn, [75_000, 75_000], allotment: 3);
    // Menginap satu malam di malam pertama, dengan 2 extrabed.
    bookNights($this->room, [$this->checkIn->toDateString()], 1, BookingStatus::Paid, extrabeds: 2);
    // Check-out tepat di tanggal check-in, booking kedaluwarsa, dan booking hotel lain tidak dihitung.
    bookNights($this->room, [$this->checkIn->subDay()->toDateString()], 1, BookingStatus::Paid, extrabeds: 3);
    bookNights($this->room, [$this->checkIn->toDateString()], 1, BookingStatus::Expired, extrabeds: 3);
    bookNights(roomFor(Hotel::factory()->create()), [$this->checkIn->toDateString()], 1, BookingStatus::Paid, extrabeds: 3);

    $quoter = app(Quoter::class);
    $stay = new Stay($this->checkIn, 2, 1, 2);

    expect($quoter->quote($this->room, $stay, 1)->extrabed->unitsLeft)->toBe(1)
        ->and($quoter->quote($this->room, $stay, 1)->problem())->toBeNull()
        ->and($quoter->quote($this->room, $stay, 2)->problem())->toBe('extrabed_unavailable');
});

it('tidak bisa memesan extrabed tanpa tarif, dengan tarif 0, atau di kamar yang tidak menerimanya', function (): void {
    $stay = new Stay($this->checkIn, 2, 1, 2);
    $quoter = app(Quoter::class);

    extrabedRates($this->hotel, $this->checkIn, [75_000]);
    expect($quoter->quote($this->room, $stay, 1)->problem())->toBe('extrabed_unavailable');

    ExtrabedRate::query()->create(['hotel_id' => $this->hotel->id, 'date' => $this->checkIn->addDay()->toDateString(), 'price' => 0, 'allotment' => 3]);
    expect($quoter->quote($this->room, $stay, 1)->problem())->toBe('extrabed_unavailable');

    $noExtrabed = roomFor($this->hotel, ['name' => 'Tanpa Extrabed', 'allows_extrabed' => false]);
    ratesFrom($noExtrabed, $this->checkIn, [300_000, 300_000]);
    expect($quoter->quote($noExtrabed, $stay, 1)->problem())->toBe('extrabed_not_allowed')
        ->and($quoter->quote($noExtrabed, $stay, 0)->problem())->toBeNull();
});

it('memakai biaya admin dan batas bayar dari akun Doku, mendahulukan akun khusus hotel', function (): void {
    $stay = new Stay($this->checkIn, 2, 1, 2);
    $quoter = app(Quoter::class);

    expect($quoter->quote($this->room, $stay, 0)->terms->dueMinutes)->toBe(30)
        ->and($quoter->quote($this->room, $stay, 0)->fee())->toBe(0);

    $account = ['gateway' => GatewayCode::Doku, 'client_id' => 'id-uji', 'secret_key' => 'rahasia-uji'];
    PaymentAccount::query()->create($account + ['hotel_id' => null, 'fee' => 4_500, 'due_minutes' => 30]);
    PaymentAccount::query()->create($account + ['hotel_id' => $this->hotel->id, 'fee' => 2_500, 'due_minutes' => 45, 'is_active' => false]);
    expect($quoter->quote($this->room, $stay, 0)->fee())->toBe(4_500);

    PaymentAccount::query()->create($account + ['hotel_id' => $this->hotel->id, 'fee' => 2_500, 'due_minutes' => 45]);
    $quote = $quoter->quote($this->room, $stay, 0);
    expect($quote->fee())->toBe(2_500)
        ->and($quote->terms->dueMinutes)->toBe(45)
        ->and($quote->amountDue())->toBe(652_500);
});

// Pembuatan booking

it('membuat booking yang menunggu pembayaran beserta tagihannya', function (): void {
    extrabedRates($this->hotel, $this->checkIn, [75_000, 90_000]);

    $payment = app(PlaceBooking::class)->place($this->member, bookingRequest($this, [
        'extrabeds' => 1, 'pickup' => PickupPoint::Station, 'request' => 'Tiba malam',
    ]));
    $booking = Booking::query()->with(['rooms', 'nights'])->sole();

    expect($payment->booking->is($booking))->toBeTrue()
        ->and($booking->code)->toMatch('/^DM-[2-9A-HJKMNP-Z]{6}$/')
        ->and($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->source)->toBe(BookingSource::Web)
        ->and($booking->member_id)->toBe($this->member->id)
        ->and($booking->check_in_date->toDateString())->toBe($this->checkIn->toDateString())
        ->and($booking->check_out_date->toDateString())->toBe($this->checkIn->addDays(2)->toDateString())
        ->and($booking->guest_count)->toBe(2)
        ->and($booking->guest_name)->toBe('Siti Aminah')
        ->and($booking->guest_email)->toBe('tamu@example.test')
        ->and($booking->guest_phone)->toBe('0812 3456 7890')
        ->and($booking->room_subtotal)->toBe(650_000)
        ->and($booking->extrabed_quantity)->toBe(1)
        ->and($booking->extrabed_total)->toBe(165_000)
        ->and($booking->total)->toBe(815_000)
        ->and($booking->payment_fee)->toBe(0)
        ->and($booking->pickup_point)->toBe(PickupPoint::Station)
        ->and($booking->special_request)->toBe('Tiba malam')
        ->and($booking->expires_at?->equalTo(now()->addMinutes(30)))->toBeTrue();

    expect($booking->rooms)->toHaveCount(1)
        ->and($booking->rooms->first()?->quantity)->toBe(1)
        ->and($booking->rooms->first()?->subtotal)->toBe(650_000)
        ->and($booking->nights->sortBy('date')->map(fn ($night): array => [$night->date->toDateString(), $night->quantity, $night->unit_price])->values()->all())
        ->toBe([[$this->checkIn->toDateString(), 1, 300_000], [$this->checkIn->addDay()->toDateString(), 1, 350_000]]);

    expect($payment->gateway)->toBe(GatewayCode::Fake)
        ->and($payment->invoice_number)->toBe($booking->code)
        ->and($payment->amount)->toBe(815_000)
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->checkout_url)->toEndWith('/payments/fake/'.$booking->code)
        ->and($payment->gateway_reference)->toBe('FAKE-'.$booking->code);

    // Kamar dan extrabed yang dipesan langsung berkurang dari sisa.
    expect(unitsLeft($this))->toBe(1)
        ->and(app(Quoter::class)->quote($this->room, new Stay($this->checkIn, 2, 1, 2), 1)->extrabed->unitsLeft)->toBe(2);
});

it('menolak bila tagihan berbeda dari yang ditampilkan, tanpa menulis apa pun', function (): void {
    expect(fn () => app(PlaceBooking::class)->place($this->member, bookingRequest($this, ['expected' => 600_000])))
        ->toThrow(fn (PriceChanged $exception) => expect($exception->amountDue)->toBe(650_000));

    expect(Booking::query()->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0);
});

it('menolak bila kamar terakhir sudah dipesan', function (): void {
    bookNights($this->room, [$this->checkIn->toDateString()], 2, BookingStatus::Pending);

    expect(fn () => app(PlaceBooking::class)->place($this->member, bookingRequest($this, ['expected' => 650_000])))
        ->toThrow(fn (BookingUnavailable $exception) => expect($exception->reason)->toBe('sold_out'));

    expect(Booking::query()->count())->toBe(1);
});

it('tidak membuat booking bila penyedia pembayaran belum diatur', function (): void {
    $this->app->bind(PaymentGateway::class, fn (): PaymentGateway => new UnconfiguredGateway);

    expect(fn () => app(PlaceBooking::class)->place($this->member, bookingRequest($this)))->toThrow(PaymentUnavailable::class);
    expect(Booking::query()->count())->toBe(0);
});

it('menandai booking gagal dan mengembalikan stok bila tagihan gagal dibuat', function (): void {
    $this->app->bind(PaymentGateway::class, fn (): PaymentGateway => new class implements PaymentGateway
    {
        public function code(): GatewayCode
        {
            return GatewayCode::Fake;
        }

        public function isConfigured(): bool
        {
            return true;
        }

        public function createCheckout(Payment $payment, Booking $booking): Checkout
        {
            throw new PaymentUnavailable('Waktu habis');
        }
    });

    expect(fn () => app(PlaceBooking::class)->place($this->member, bookingRequest($this)))->toThrow(PaymentUnavailable::class);

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Failed)
        ->and(Payment::query()->sole()->status)->toBe(PaymentStatus::Failed)
        ->and(unitsLeft($this))->toBe(2);
});

// Pembayaran dan kedaluwarsa

it('menandai lunas hanya dengan nominal yang sama, dan hanya sekali', function (): void {
    $payment = app(PlaceBooking::class)->place($this->member, bookingRequest($this));
    $settle = app(SettleBooking::class);

    expect($settle->paid($payment, 649_999))->toBeFalse()
        ->and($payment->booking->fresh()?->status)->toBe(BookingStatus::Pending);

    expect($settle->paid($payment, 650_000, 'BCA'))->toBeTrue();
    $payment->refresh();
    $booking = Booking::query()->sole();

    expect($booking->status)->toBe(BookingStatus::Paid)
        ->and($booking->paid_at?->equalTo(now()))->toBeTrue()
        ->and($payment->status)->toBe(PaymentStatus::Paid)
        ->and($payment->paid_amount)->toBe(650_000)
        ->and($payment->method)->toBe('BCA')
        ->and($settle->paid($payment, 650_000))->toBeFalse()
        // Booking lunas tetap memegang kamarnya.
        ->and(unitsLeft($this))->toBe(1);
});

it('mengubah booking dan tagihan yang lewat batas bayar menjadi kedaluwarsa, sehingga stoknya kembali', function (): void {
    $overdue = app(PlaceBooking::class)->place($this->member, bookingRequest($this));
    $paid = app(PlaceBooking::class)->place($this->member, bookingRequest($this));
    app(SettleBooking::class)->paid($paid, $paid->amount);
    expect(unitsLeft($this))->toBe(0);

    $this->travel(29)->minutes();
    $later = $this->checkIn->addDays(5);
    ratesFrom($this->room, $later, [300_000]);
    $recent = app(PlaceBooking::class)->place($this->member, bookingRequest($this, ['stay' => new Stay($later, 1, 1, 2)]));

    $this->travel(2)->minutes();
    $this->artisan('bookings:expire')->expectsOutputToContain('Booking kedaluwarsa: 1')->assertSuccessful();

    expect($overdue->booking->fresh()?->status)->toBe(BookingStatus::Expired)
        ->and($overdue->fresh()?->status)->toBe(PaymentStatus::Expired)
        ->and($paid->booking->fresh()?->status)->toBe(BookingStatus::Paid)
        ->and($recent->booking->fresh()?->status)->toBe(BookingStatus::Pending)
        ->and(unitsLeft($this))->toBe(1);

    $this->artisan('schedule:list')->expectsOutputToContain('bookings:expire');
});

// Potongan

it('menyimpan potongan kode promo di booking, dan kuotanya kembali bila booking kedaluwarsa', function (): void {
    $promo = promoCode(['quota' => 1]);
    $stay = new Stay($this->checkIn, 2, 1, 2);

    $payment = app(PlaceBooking::class)->place($this->member, bookingRequest($this, ['promo' => 'HEMAT50']));
    $booking = Booking::query()->with('discounts')->sole();

    expect($booking->discount_total)->toBe(50_000)
        ->and($booking->total)->toBe(600_000)
        ->and($payment->amount)->toBe(600_000)
        ->and($booking->discounts)->toHaveCount(1)
        ->and($booking->discounts->first()?->type)->toBe(BookingDiscountType::PromoCode)
        ->and($booking->discounts->first()?->promo_code_id)->toBe($promo->id)
        ->and($booking->discounts->first()?->label)->toBe('Kode HEMAT50')
        ->and($booking->discounts->first()?->amount)->toBe(50_000);

    $other = Member::factory()->create();
    expect(app(Quoter::class)->quote($this->room, $stay, 0, $other, 'HEMAT50')->promo->problem)->toBe('quota_reached');

    $this->travel(31)->minutes();
    $this->artisan('bookings:expire')->assertSuccessful();
    expect(app(Quoter::class)->quote($this->room, $stay, 0, $other, 'HEMAT50')->promo->isValid())->toBeTrue();
});

it('menolak booking bila kode promo habis setelah rincian ditampilkan', function (): void {
    promoCode(['quota' => 1]);
    $request = bookingRequest($this, ['promo' => 'HEMAT50', 'expected' => 600_000]);

    // Member lain lebih dulu memakai kuota terakhir.
    app(PlaceBooking::class)->place(Member::factory()->create(), bookingRequest($this, ['promo' => 'HEMAT50', 'expected' => 600_000]));

    expect(fn () => app(PlaceBooking::class)->place($this->member, $request))
        ->toThrow(fn (BookingUnavailable $exception) => expect($exception->reason)->toBe('promo:quota_reached'));
    expect(Booking::query()->count())->toBe(1);
});

it('menyimpan potongan tamu berulang di booking', function (): void {
    $this->seed(LoyaltyTierSeeder::class);
    pastPaidStays($this->member, roomFor(Hotel::factory()->create()), 3);

    app(PlaceBooking::class)->place($this->member, bookingRequest($this, ['expected' => 617_500]));
    $booking = Booking::query()->where('member_id', $this->member->id)->where('status', BookingStatus::Pending)->with('discounts')->sole();

    expect($booking->discount_total)->toBe(32_500)
        ->and($booking->discounts->sole()->type)->toBe(BookingDiscountType::Loyalty)
        ->and($booking->discounts->sole()->promo_code_id)->toBeNull()
        ->and($booking->discounts->sole()->label)->toBe('Tamu berulang 5%');
});
