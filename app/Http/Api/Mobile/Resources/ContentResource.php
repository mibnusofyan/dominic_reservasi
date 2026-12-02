<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Resources;

use App\Domain\Catalog\CatalogItem;
use App\Domain\Catalog\Event;
use App\Domain\Inventory\ExtrabedAvailability;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Review;
use App\Http\Api\Mobile\Support\ImageSet;
use App\Http\Api\Mobile\Support\Text;
use Carbon\CarbonInterface;

/**
 * Bentuk JSON konten hotel lainnya (KONTRAK-API.md §3.6–§3.10): paket, promo, acara, ulasan, dan extrabed.
 */
final class ContentResource
{
    /**
     * Paket atau promo. Relasi hotel dan media harus sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function offer(CatalogItem $item): array
    {
        return [
            'id' => $item->id,
            'hotel' => HotelResource::ref($item->hotel),
            'name' => $item->name,
            'summary' => Text::summary($item->description),
            'description' => Text::plain($item->description),
            'image' => ImageSet::first($item->imageSet('image')),
        ];
    }

    /**
     * Acara atau berita hotel. Relasi hotel dan media harus sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function event(Event $event): array
    {
        return [
            'id' => $event->id,
            'hotel' => HotelResource::ref($event->hotel),
            'title' => $event->title,
            'starts_on' => self::date($event->getAttribute('starts_on')),
            'ends_on' => self::date($event->getAttribute('ends_on')),
            'summary' => Text::summary($event->content),
            'description' => Text::plain($event->content),
            'image' => ImageSet::first($event->imageSet('image')),
        ];
    }

    /**
     * Ulasan yang tampil. Seperti beranda situs: nama depan dan inisial tamu, serta bulan menginap tanpa tanggalnya.
     * Relasi member dan booking harus sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function review(Review $review): array
    {
        return [
            'id' => $review->id,
            'reviewer_name' => $review->member->publicName(),
            'rating' => $review->rating,
            'comment' => Text::trimmed($review->comment),
            'stay_month' => $review->booking->check_in_date->format('Y-m'),
            'reply' => Text::trimmed($review->reply),
            'replied_at' => $review->reply === null ? null : $review->replied_at?->toIso8601String(),
        ];
    }

    /**
     * Ulasan member untuk bookingnya sendiri (KONTRAK-API.md §6.1): ulasan §3.7 ditambah status moderasinya dan waktu
     * dikirim, apa pun statusnya. Relasi member dan booking harus sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function myReview(Review $review): array
    {
        return self::review($review) + [
            'status' => $review->status->value,
            'created_at' => $review->created_at?->toIso8601String(),
        ];
    }

    /**
     * Harga dan sisa extrabed sebuah hotel untuk satu masa menginap, dari ExtrabedStock dengan jumlah 1.
     *
     * @return array<string, mixed>
     */
    public static function extrabed(ExtrabedAvailability $extrabeds, Stay $stay): array
    {
        // Seperti checkout: extrabed hanya bisa dipesan bila setiap malam sudah berharga dan sisanya cukup.
        $priced = count($extrabeds->nightlyPrices) === $stay->nights;
        $available = $priced && $extrabeds->unitsLeft > 0;

        return [
            'check_in' => $stay->checkIn->toDateString(),
            'check_out' => $stay->checkOut()->toDateString(),
            'nights' => $stay->nights,
            'available' => $available,
            'units_left' => $extrabeds->unitsLeft,
            'max_quantity' => $available ? min((int) config('booking.max_extrabeds'), $extrabeds->unitsLeft) : 0,
            'price_per_unit' => $priced ? array_sum($extrabeds->nightlyPrices) : null,
            'nightly_prices' => array_map(static fn (string $date): array => [
                'date' => $date,
                'price' => $extrabeds->nightlyPrices[$date] ?? null,
            ], $stay->nightDates()),
        ];
    }

    /**
     * Tanggal acara. Kolomnya di-cast "date" oleh Event, jadi nilainya Carbon atau null.
     */
    private static function date(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toDateString() : null;
    }
}
