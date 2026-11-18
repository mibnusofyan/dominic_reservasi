<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\PlaceBooking;
use App\Domain\Booking\Quoter;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Promotion\PromoDiscountType;
use Carbon\CarbonImmutable;
use Database\Seeders\LoyaltyTierSeeder;

/*
 * Kasus emas harga untuk aturan baru (RENCANA-REWRITE.md Fase 5). Aturan ini tidak ada di sistem lama, jadi nilainya
 * dihitung manual dari aturannya: extrabed per malam (C-07), kode promo (C-08), dan diskon tamu berulang dengan angka
 * sementara 5% setelah 3 kali menginap (MATRIKS-FITUR.md A.7). Subtotal kamar mengikuti kasus emas sistem lama
 * (tests/Feature/Booking/AvailabilitySearchTest.php). Biaya admin Rp4.500, seperti kasus emas lama.
 *
 *  nights       harga kamar per malam, mulai tanggal check-in
 *  rooms        jumlah kamar
 *  extrabeds    harga extrabed per malam, dan jumlah extrabed
 *  promo        [tipe, nilai, batas potongan] atau null
 *  stays        jumlah menginap lunas sebelumnya
 */
dataset('kasus emas aturan baru', [
    'extrabed dihitung per malam' => [
        [300_000, 300_000], 1, [[75_000, 90_000], 2], null, 0,
        ['rooms' => 600_000, 'extrabed' => 330_000, 'discount' => 0, 'total' => 930_000, 'amount_due' => 934_500],
    ],
    'kode promo nominal' => [
        [500_000], 1, [[], 0], [PromoDiscountType::Fixed, 50_000, null], 0,
        ['rooms' => 500_000, 'extrabed' => 0, 'discount' => 50_000, 'total' => 450_000, 'amount_due' => 454_500],
    ],
    'kode promo persen dengan batas potongan' => [
        [300_000, 400_000], 2, [[80_000, 80_000], 1], [PromoDiscountType::Percent, 10, 100_000], 0,
        ['rooms' => 1_400_000, 'extrabed' => 160_000, 'discount' => 100_000, 'total' => 1_460_000, 'amount_due' => 1_464_500],
    ],
    'tamu berulang 5% dari kamar dan extrabed' => [
        [300_000, 300_000], 1, [[50_000, 50_000], 1], null, 3,
        ['rooms' => 600_000, 'extrabed' => 100_000, 'discount' => 35_000, 'total' => 665_000, 'amount_due' => 669_500],
    ],
    'kode promo lebih besar dari diskon tamu berulang' => [
        [300_000, 300_000], 1, [[], 0], [PromoDiscountType::Fixed, 50_000, null], 3,
        ['rooms' => 600_000, 'extrabed' => 0, 'discount' => 50_000, 'total' => 550_000, 'amount_due' => 554_500],
    ],
    'diskon tamu berulang lebih besar dari kode promo' => [
        [300_000, 300_000], 1, [[], 0], [PromoDiscountType::Fixed, 20_000, null], 3,
        ['rooms' => 600_000, 'extrabed' => 0, 'discount' => 30_000, 'total' => 570_000, 'amount_due' => 574_500],
    ],
]);

it('menghitung dan menyimpan harga sesuai kasus emas aturan baru', function (array $nights, int $rooms, array $extrabeds, ?array $promo, int $stays, array $expected): void {
    $hotel = Hotel::factory()->create(['code' => 'DM']);
    $room = roomFor($hotel, ['capacity' => 2, 'allows_extrabed' => true]);
    $checkIn = CarbonImmutable::today()->addDays(10);
    $member = Member::factory()->create();
    ratesFrom($room, $checkIn, $nights);
    [$extrabedPrices, $extrabedCount] = $extrabeds;
    foreach ($extrabedPrices as $offset => $price) {
        ExtrabedRate::query()->create(['hotel_id' => $hotel->id, 'date' => $checkIn->addDays($offset)->toDateString(), 'price' => $price, 'allotment' => 5]);
    }
    PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'client_id' => 'id-uji', 'secret_key' => 'rahasia-uji', 'fee' => 4_500, 'due_minutes' => 30]);
    $this->seed(LoyaltyTierSeeder::class);
    if ($stays > 0) {
        pastPaidStays($member, roomFor(Hotel::factory()->create()), $stays);
    }
    $code = null;
    if ($promo !== null) {
        $code = promoCode(['code' => 'EMAS', 'discount_type' => $promo[0], 'discount_value' => $promo[1], 'max_discount' => $promo[2]])->code;
    }

    $stay = new Stay($checkIn, count($nights), $rooms, $rooms);
    $quote = app(Quoter::class)->quote($room, $stay, $extrabedCount, $member, $code);

    expect([
        'rooms' => $quote->roomSubtotal(),
        'extrabed' => $quote->extrabedTotal(),
        'discount' => $quote->discountTotal(),
        'total' => $quote->total(),
        'amount_due' => $quote->amountDue(),
    ])->toBe($expected);

    $payment = app(PlaceBooking::class)->place($member, new BookingRequest(
        hotel: $hotel, room: $room, stay: $stay, extrabeds: $extrabedCount, pickupPoint: null, specialRequest: null,
        guestName: 'Tamu Emas', guestPhone: '081234567890', expectedAmount: $expected['amount_due'], promoCode: $code,
    ));
    $booking = Booking::query()->with('discounts')->findOrFail($payment->booking_id);

    expect([
        'rooms' => $booking->room_subtotal,
        'extrabed' => $booking->extrabed_total,
        'discount' => $booking->discount_total,
        'total' => $booking->total,
        'amount_due' => $payment->amount,
    ])->toBe($expected)
        ->and((int) $booking->discounts->sum('amount'))->toBe($expected['discount']);
})->with('kasus emas aturan baru');
