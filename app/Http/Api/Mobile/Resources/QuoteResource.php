<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Resources;

use App\Domain\Booking\Quote;
use App\Domain\Catalog\Room;
use App\Domain\Inventory\Stay;
use App\Domain\Promotion\AppliedDiscount;
use App\Domain\Promotion\BookingDiscountType;
use App\Domain\Promotion\PromoCheck;
use App\Http\Api\Mobile\Support\ImageSet;
use App\Support\Money;

/**
 * Objek Quote (docs/mobile/KONTRAK-API.md §5.1): rincian harga dari Quoter, sama dengan halaman checkout situs. Dipakai
 * jawaban POST /bookings/quote dan error.quote pada PRICE_CHANGED dan PROMO_CODE_REJECTED.
 */
final class QuoteResource
{
    /**
     * @return array<string, mixed>
     */
    public static function make(Quote $quote): array
    {
        $room = $quote->roomModel();
        $stay = $quote->stay();

        return [
            'hotel' => HotelResource::ref($room->hotel),
            'room' => self::room($room),
            'check_in' => $stay->checkIn->toDateString(),
            'check_out' => $stay->checkOut()->toDateString(),
            'nights' => $stay->nights,
            'rooms' => $stay->rooms,
            'guests' => $stay->guests,
            'bookable' => $quote->isBookable(),
            'problem' => $quote->problem(),
            'availability_status' => $quote->room->status->value,
            'units_left' => $quote->room->unitsLeft,
            'nightly_prices' => self::nights($stay, $quote->room->nightlyPrices),
            'room_subtotal' => $quote->roomSubtotal(),
            'extrabed' => self::extrabed($quote),
            'promo' => self::promo($quote),
            'loyalty' => [
                'paid_stays' => $quote->loyalty->paidStays,
                'percent' => $quote->loyalty->tier?->discount_percent,
                'amount' => $quote->loyalty->amount,
            ],
            'discount' => $quote->discount === null ? null : self::discount($quote->discount),
            'subtotal' => $quote->subtotal(),
            'discount_total' => $quote->discountTotal(),
            'total' => $quote->total(),
            'fee' => $quote->fee(),
            'amount_due' => $quote->amountDue(),
            'payment_due_minutes' => $quote->terms->dueMinutes,
            'pickup_available' => (bool) $room->hotel->offers_pickup,
        ];
    }

    /**
     * Alasan kode promo tidak bisa dipakai, dalam bahasa permintaan; teksnya sama dengan halaman checkout situs.
     */
    public static function promoMessage(PromoCheck $promo, string $problem): string
    {
        return __('site.checkout.promo_problem.'.$problem, ['amount' => Money::rupiah($promo->promo->min_spend ?? 0)]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function room(Room $room): array
    {
        return [
            'id' => $room->id,
            'name' => $room->name,
            'bed_type' => $room->bed_type->value,
            'image' => ImageSet::first($room->imageSet('images')),
        ];
    }

    /**
     * Harga per malam untuk setiap malam masa menginap; malam tanpa tarif bernilai null.
     *
     * @param  array<string, int>  $prices  harga per tanggal
     * @return list<array{date: string, price: int|null}>
     */
    private static function nights(Stay $stay, array $prices): array
    {
        return array_map(static fn (string $date): array => [
            'date' => $date,
            'price' => $prices[$date] ?? null,
        ], $stay->nightDates());
    }

    /**
     * @return array<string, mixed>
     */
    private static function extrabed(Quote $quote): array
    {
        $extrabed = $quote->extrabed;
        $stay = $quote->stay();
        $allowed = (bool) $quote->roomModel()->allows_extrabed;
        // Seperti checkout situs: extrabed ditawarkan bila kamarnya mengizinkan, setiap malam berharga, dan sisanya ada.
        $priced = count($extrabed->nightlyPrices) === $stay->nights;
        $offered = $allowed && $priced && $extrabed->unitsLeft > 0;

        return [
            'allowed' => $allowed,
            'quantity' => $extrabed->quantity,
            'max_quantity' => $offered ? min((int) config('booking.max_extrabeds'), $extrabed->unitsLeft) : 0,
            'price_per_unit' => $priced ? array_sum($extrabed->nightlyPrices) : null,
            'nightly_prices' => self::nights($stay, $extrabed->nightlyPrices),
            'total' => $quote->extrabedTotal(),
        ];
    }

    /**
     * Hasil pemeriksaan kode promo, atau null bila tamu tidak memasukkan kode.
     *
     * @return array<string, mixed>|null
     */
    private static function promo(Quote $quote): ?array
    {
        $promo = $quote->promo;

        if (! $promo->requested()) {
            return null;
        }

        $applied = $quote->discount?->type === BookingDiscountType::PromoCode;

        return [
            'code' => $promo->code,
            'valid' => $promo->isValid(),
            'applied' => $applied,
            'problem' => $promo->problem,
            'message' => match (true) {
                $promo->problem !== null => self::promoMessage($promo, $promo->problem),
                // Kode berlaku, tetapi potongan tamu berulang lebih besar; potongan tidak digabung.
                ! $applied => __('site.checkout.promo_not_better'),
                default => null,
            },
            'amount' => $promo->amount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function discount(AppliedDiscount $discount): array
    {
        return [
            'type' => $discount->type->value,
            'label' => $discount->type === BookingDiscountType::PromoCode
                ? __('site.checkout.discount_promo', ['code' => (string) $discount->promo?->code])
                : __('site.checkout.discount_loyalty', ['percent' => (string) $discount->percent]),
            'amount' => $discount->amount,
            'percent' => $discount->percent,
        ];
    }
}
