<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Promotion\BookingDiscountType;
use App\Domain\Promotion\Discounts;
use App\Domain\Promotion\LoyaltyCheck;
use App\Domain\Promotion\LoyaltyTier;
use App\Domain\Promotion\PromoCheck;
use App\Domain\Promotion\PromoDiscountType;
use Database\Seeders\LoyaltyTierSeeder;

beforeEach(function (): void {
    $this->hotel = Hotel::factory()->create();
    $this->room = roomFor($this->hotel);
    $this->member = Member::factory()->create();
    $this->discounts = app(Discounts::class);
});

function promoFor(object $test, mixed $input, int $base = 600_000, ?Member $member = null): PromoCheck
{
    return $test->discounts->promo($input, $test->hotel->id, $member ?? $test->member, $base);
}

// Kode promo

it('menghitung potongan kode nominal dan persen beserta batasnya', function (): void {
    promoCode(['code' => 'HEMAT50']);
    promoCode(['code' => 'DISKON10', 'discount_type' => PromoDiscountType::Percent, 'discount_value' => 10, 'max_discount' => 100_000]);
    promoCode(['code' => 'PERSEN10', 'discount_type' => PromoDiscountType::Percent, 'discount_value' => 10]);

    expect(promoFor($this, 'HEMAT50')->amount)->toBe(50_000)
        ->and(promoFor($this, 'DISKON10')->amount)->toBe(60_000)
        ->and(promoFor($this, 'DISKON10', 1_560_000)->amount)->toBe(100_000)
        // Persen dibulatkan ke bawah ke rupiah.
        ->and(promoFor($this, 'PERSEN10', 333_333)->amount)->toBe(33_333);
});

it('membakukan kode yang dimasukkan tamu', function (): void {
    promoCode(['code' => 'HEMAT50']);

    $check = promoFor($this, ' hemat 50 ');

    expect($check->code)->toBe('HEMAT50')
        ->and($check->isValid())->toBeTrue()
        ->and(promoFor($this, '   ')->requested())->toBeFalse()
        ->and(promoFor($this, null)->requested())->toBeFalse();
});

it('menolak kode yang tidak ada, nonaktif, milik hotel lain, atau di luar masa berlakunya', function (): void {
    promoCode(['code' => 'NONAKTIF', 'is_active' => false]);
    promoCode(['code' => 'HOTELLAIN', 'hotel_id' => Hotel::factory()->create()->id]);
    promoCode(['code' => 'HOTELINI', 'hotel_id' => $this->hotel->id]);
    promoCode(['code' => 'BESOK', 'starts_on' => today()->addDay()->toDateString()]);
    promoCode(['code' => 'KEMARIN', 'ends_on' => today()->subDay()->toDateString()]);
    promoCode(['code' => 'HARIINI', 'starts_on' => today()->toDateString(), 'ends_on' => today()->toDateString()]);

    $problems = collect(['TIDAKADA', 'NONAKTIF', 'HOTELLAIN', 'HOTELINI', 'BESOK', 'KEMARIN', 'HARIINI'])
        ->mapWithKeys(fn (string $code): array => [$code => promoFor($this, $code)->problem])
        ->all();

    expect($problems)->toBe([
        'TIDAKADA' => 'not_found',
        'NONAKTIF' => 'not_found',
        'HOTELLAIN' => 'wrong_hotel',
        'HOTELINI' => null,
        'BESOK' => 'not_started',
        'KEMARIN' => 'ended',
        'HARIINI' => null,
    ]);
});

it('memeriksa minimal transaksi dan potongan yang menghabiskan seluruh subtotal', function (): void {
    promoCode(['code' => 'MINIMAL', 'min_spend' => 700_000]);
    promoCode(['code' => 'BESAR', 'discount_value' => 600_000]);

    expect(promoFor($this, 'MINIMAL')->problem)->toBe('min_spend')
        ->and(promoFor($this, 'MINIMAL', 700_000)->isValid())->toBeTrue()
        ->and(promoFor($this, 'BESAR')->problem)->toBe('too_large')
        ->and(promoFor($this, 'BESAR')->amount)->toBe(0);
});

it('menghitung kuota dan batas per member dari booking yang masih menunggu atau lunas', function (): void {
    $promo = promoCode(['quota' => 2]);
    $other = Member::factory()->create();
    $date = [today()->addDays(10)->toDateString()];

    usePromo(bookNights($this->room, $date, 1, BookingStatus::Expired, member: $this->member), $promo);
    usePromo(bookNights($this->room, $date, 1, BookingStatus::Failed), $promo);
    // Booking yang kedaluwarsa atau gagal mengembalikan kuotanya, juga batas per member.
    expect(promoFor($this, 'HEMAT50')->isValid())->toBeTrue();

    usePromo(bookNights($this->room, $date, 1, BookingStatus::Pending, member: $this->member), $promo);
    expect(promoFor($this, 'HEMAT50')->problem)->toBe('already_used')
        ->and(promoFor($this, 'HEMAT50', member: $other)->isValid())->toBeTrue();

    usePromo(bookNights($this->room, $date, 1, BookingStatus::Paid), $promo);
    expect(promoFor($this, 'HEMAT50', member: $other)->problem)->toBe('quota_reached');
});

// Diskon tamu berulang

it('memberi diskon tamu berulang setelah tiga kali menginap lunas di hotel mana pun', function (): void {
    $this->seed(LoyaltyTierSeeder::class);
    $otherHotelRoom = roomFor(Hotel::factory()->create());

    pastPaidStays($this->member, $this->room, 1);
    pastPaidStays($this->member, $otherHotelRoom, 1);
    // Tidak dihitung: menunggu pembayaran, kedaluwarsa, lunas tetapi check-out hari ini atau nanti.
    bookNights($this->room, [today()->subDays(5)->toDateString()], 1, BookingStatus::Pending, member: $this->member);
    bookNights($this->room, [today()->subDays(6)->toDateString()], 1, BookingStatus::Expired, member: $this->member);
    bookNights($this->room, [today()->subDay()->toDateString()], 1, BookingStatus::Paid, member: $this->member);
    bookNights($this->room, [today()->addDays(3)->toDateString()], 1, BookingStatus::Paid, member: $this->member);

    $two = $this->discounts->loyalty($this->member, 650_000);
    expect($two->paidStays)->toBe(2)
        ->and($two->tier)->toBeNull()
        ->and($two->amount)->toBe(0);

    pastPaidStays($this->member, $otherHotelRoom, 1);
    $three = $this->discounts->loyalty($this->member, 650_000);
    expect($three->paidStays)->toBe(3)
        ->and($three->tier?->discount_percent)->toBe(5)
        ->and($three->amount)->toBe(32_500)
        ->and($this->discounts->loyalty(null, 650_000)->amount)->toBe(0);
});

it('memakai tingkat tertinggi yang tercapai beserta batas potongannya', function (): void {
    LoyaltyTier::query()->create(['min_paid_stays' => 3, 'discount_percent' => 5, 'is_active' => true]);
    LoyaltyTier::query()->create(['min_paid_stays' => 5, 'discount_percent' => 10, 'max_discount' => 50_000, 'is_active' => true]);
    LoyaltyTier::query()->create(['min_paid_stays' => 6, 'discount_percent' => 20, 'is_active' => false]);
    pastPaidStays($this->member, $this->room, 6);

    $check = $this->discounts->loyalty($this->member, 1_000_000);

    expect($check->tier?->min_paid_stays)->toBe(5)
        ->and($check->amount)->toBe(50_000);
});

// Pilihan potongan

it('memakai potongan yang lebih besar tanpa menggabungkan keduanya', function (): void {
    $tier = new LoyaltyTier(['min_paid_stays' => 3, 'discount_percent' => 5]);
    $promo = fn (int $amount): PromoCheck => new PromoCheck('HEMAT', promoCode(['code' => 'HEMAT'.$amount, 'discount_value' => $amount]), null, $amount);
    $loyalty = new LoyaltyCheck(3, $tier, 30_000);

    $promoWins = Discounts::choose($promo(50_000), $loyalty);
    expect($promoWins?->type)->toBe(BookingDiscountType::PromoCode)
        ->and($promoWins?->amount)->toBe(50_000)
        ->and($promoWins?->label)->toBe('Kode HEMAT');

    $loyaltyWins = Discounts::choose($promo(20_000), $loyalty);
    expect($loyaltyWins?->type)->toBe(BookingDiscountType::Loyalty)
        ->and($loyaltyWins?->amount)->toBe(30_000)
        ->and($loyaltyWins?->label)->toBe('Tamu berulang 5%');

    // Sama besar: diskon tamu berulang, supaya kuota kode tidak terpakai.
    expect(Discounts::choose($promo(30_000), $loyalty)?->type)->toBe(BookingDiscountType::Loyalty)
        ->and(Discounts::choose(PromoCheck::none(), LoyaltyCheck::none()))->toBeNull();
});
