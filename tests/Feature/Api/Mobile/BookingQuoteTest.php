<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\Quoter;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Tests\Support\MobileAccount;
use Tests\Support\MobileBooking;
use Tests\Support\MobileCatalog;

/*
 * POST /bookings/quote (docs/mobile/KONTRAK-API.md §5.2): rincian harga dari Quoter situs, untuk kamar dan masa menginap
 * contoh MobileBooking.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    MobileAccount::countries();
    MobileCatalog::seed();
    $this->member = MobileAccount::member();
    $this->withToken(MobileAccount::token($this->member))->withHeader('Accept-Language', 'id');
});

/**
 * @param  array<string, mixed>  $overrides
 */
function mobileQuote(array $overrides = []): TestResponse
{
    return test()->postJson(MobileBooking::API.'bookings/quote', MobileBooking::quoteBody($overrides));
}

it('menghitung rincian dengan Quoter yang sama dengan checkout situs', function (): void {
    $response = mobileQuote(['extrabeds' => 1])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $quote = app(Quoter::class)->quote(Room::query()->findOrFail(11), new Stay(CarbonImmutable::parse('2026-12-04'), 2, 1, 2), 1, $this->member);

    expect($response->json('data'))->toMatchArray([
        'hotel' => ['id' => 1, 'name' => 'Dominic Hotel Purwokerto'],
        'check_in' => '2026-12-04',
        'check_out' => '2026-12-06',
        'nights' => 2,
        'rooms' => 1,
        'guests' => 2,
        'bookable' => true,
        'problem' => null,
        'availability_status' => 'available',
        'units_left' => 3,
        'nightly_prices' => [['date' => '2026-12-04', 'price' => 450_000], ['date' => '2026-12-05', 'price' => 480_000]],
        'room_subtotal' => 930_000,
        'promo' => null,
        'loyalty' => ['paid_stays' => 0, 'percent' => null, 'amount' => 0],
        'discount' => null,
        'subtotal' => $quote->subtotal(),
        'discount_total' => 0,
        'total' => $quote->total(),
        'fee' => $quote->fee(),
        'amount_due' => $quote->amountDue(),
        'payment_due_minutes' => 30,
        'pickup_available' => true,
    ])
        ->and($response->json('data.room.id'))->toBe(11)
        ->and($response->json('data.extrabed'))->toBe([
            'allowed' => true,
            'quantity' => 1,
            'max_quantity' => 3,
            'price_per_unit' => 325_000,
            'nightly_prices' => [['date' => '2026-12-04', 'price' => 150_000], ['date' => '2026-12-05', 'price' => 175_000]],
            'total' => 325_000,
        ])
        ->and($quote->amountDue())->toBe(1_255_000);
});

it('hanya untuk member yang masuk', function (): void {
    $this->flushHeaders();

    $this->postJson(MobileBooking::API.'bookings/quote', MobileBooking::quoteBody())
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('memeriksa isian dengan batas checkout situs', function (array $overrides, array $fields): void {
    $response = mobileQuote($overrides)->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');

    expect(array_keys($response->json('error.fields')))->toBe($fields);
})->with([
    'kamar tidak dikenal' => [['room_id' => 999], ['room_id']],
    'kamar bukan angka' => [['room_id' => 'sebelas'], ['room_id']],
    'check-in kemarin' => [['check_in' => '2026-11-29'], ['check_in']],
    'kamar dan tamu melebihi batas' => [['rooms' => 6, 'guests' => 11], ['rooms', 'guests']],
    'extrabed melebihi batas' => [['extrabeds' => 6], ['extrabeds']],
    'kode promo terlalu panjang' => [['promo_code' => str_repeat('A', 31)], ['promo_code']],
]);

it('menolak kamar nonaktif dan kamar hotel di luar cakupan seperti kamar yang tidak ada', function (): void {
    Room::query()->whereKey(12)->update(['is_active' => false]);
    mobileQuote(['room_id' => 12])->assertUnprocessable()->assertJsonPath('error.fields.room_id.0', 'Kamar tidak ditemukan.');

    config(['mobile.hotels' => ['XX']]);
    mobileQuote()->assertUnprocessable()->assertJsonPath('error.fields.room_id.0', 'Kamar tidak ditemukan.');
});

it('menjawab alasan kamar tidak bisa dipesan tanpa galat, seperti halaman checkout situs', function (array $overrides, string $problem): void {
    mobileQuote($overrides)->assertOk()
        ->assertJsonPath('data.bookable', false)
        ->assertJsonPath('data.problem', $problem);
})->with([
    'jatah habis' => [['room_id' => 12], 'sold_out'],
    'tamu melebihi kapasitas' => [['guests' => 3], 'too_small'],
    'tarif belum diatur' => [['check_in' => '2026-12-10', 'check_out' => '2026-12-11'], 'rate_not_set'],
    'extrabed melebihi sisa' => [['extrabeds' => 4], 'extrabed_unavailable'],
]);

it('menolak extrabed di kamar yang tidak mengizinkannya', function (): void {
    $room = roomFor(Hotel::query()->findOrFail(1), ['allows_extrabed' => false]);
    ratesFrom($room, CarbonImmutable::parse('2026-12-04'), [400_000, 400_000]);

    mobileQuote(['room_id' => $room->id, 'extrabeds' => 1])->assertOk()
        ->assertJsonPath('data.problem', 'extrabed_not_allowed')
        ->assertJsonPath('data.extrabed.allowed', false)
        ->assertJsonPath('data.extrabed.max_quantity', 0);
});

it('menjelaskan mengapa kode promo ditolak, dengan teks halaman checkout situs', function (Closure $setup, string $problem, string $message): void {
    $setup();

    $response = mobileQuote(['promo_code' => 'hemat50'])->assertOk();

    expect($response->json('data.promo'))->toBe([
        'code' => 'HEMAT50',
        'valid' => false,
        'applied' => false,
        'problem' => $problem,
        'message' => $message,
        'amount' => 0,
    ])
        ->and($response->json('data.discount'))->toBeNull()
        ->and($response->json('data.amount_due'))->toBe(930_000)
        ->and($response->json('data.bookable'))->toBeTrue();
})->with([
    'tidak ada' => [fn () => null, 'not_found', 'Kode promo tidak ditemukan.'],
    'hotel lain' => [fn () => promoCode(['hotel_id' => Hotel::factory()->create()->id]), 'wrong_hotel', 'Kode promo ini tidak berlaku di hotel ini.'],
    'belum berlaku' => [fn () => promoCode(['starts_on' => '2026-12-01']), 'not_started', 'Kode promo ini belum berlaku.'],
    'sudah berakhir' => [fn () => promoCode(['ends_on' => '2026-11-29']), 'ended', 'Masa berlaku kode promo ini sudah habis.'],
    'belanja kurang' => [fn () => promoCode(['min_spend' => 1_000_000]), 'min_spend', 'Kode promo ini berlaku untuk pesanan minimal Rp1.000.000.'],
    'potongan menghabiskan subtotal' => [fn () => promoCode(['discount_value' => 930_000]), 'too_large', 'Potongan kode promo ini melebihi total pesanan.'],
    'kuota habis' => [function (): void {
        usePromo(bookNights(Room::query()->findOrFail(11), ['2026-12-20'], 1, BookingStatus::Paid), promoCode(['quota' => 1]));
    }, 'quota_reached', 'Kuota kode promo ini sudah habis.'],
    'sudah dipakai member' => [function (): void {
        $member = Member::query()->findOrFail(MobileAccount::MEMBER_ID);
        usePromo(bookNights(Room::query()->findOrFail(11), ['2026-12-20'], 1, BookingStatus::Paid, member: $member), promoCode());
    }, 'already_used', 'Anda sudah memakai kode promo ini.'],
]);

it('memakai potongan yang lebih besar di antara kode promo dan diskon tamu berulang', function (): void {
    provisionalLoyaltyTier();
    pastPaidStays($this->member, Room::query()->findOrFail(11), 3);
    promoCode(['code' => 'KECIL', 'discount_value' => 10_000]);
    promoCode(['code' => 'BESAR', 'discount_value' => 100_000]);

    $small = mobileQuote(['promo_code' => 'kecil'])->assertOk();

    expect($small->json('data.loyalty'))->toBe(['paid_stays' => 3, 'percent' => 5, 'amount' => 46_500])
        ->and($small->json('data.discount'))->toBe(['type' => 'loyalty', 'label' => 'Potongan tamu berulang 5%', 'amount' => 46_500, 'percent' => 5])
        ->and($small->json('data.promo'))->toBe([
            'code' => 'KECIL',
            'valid' => true,
            'applied' => false,
            'problem' => null,
            'message' => 'Potongan tamu berulang Anda lebih besar, jadi kode ini tidak dipakai.',
            'amount' => 10_000,
        ])
        ->and($small->json('data.amount_due'))->toBe(930_000 - 46_500);

    $big = mobileQuote(['promo_code' => 'BESAR'])->assertOk();

    expect($big->json('data.discount'))->toBe(['type' => 'promo_code', 'label' => 'Potongan kode BESAR', 'amount' => 100_000, 'percent' => null])
        ->and($big->json('data.promo.applied'))->toBeTrue()
        ->and($big->json('data.promo.message'))->toBeNull()
        ->and($big->json('data.amount_due'))->toBe(930_000 - 100_000);
});

it('menulis alasan kode promo dalam bahasa permintaan', function (): void {
    $this->withHeader('Accept-Language', 'en');

    mobileQuote(['promo_code' => 'TIDAKADA'])->assertOk()->assertJsonPath('data.promo.message', 'This promo code was not found.');
});
