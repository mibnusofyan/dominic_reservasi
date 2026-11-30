<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Resources;

use App\Domain\Catalog\Facility;
use App\Domain\Hotel\Hotel;
use App\Http\Api\Mobile\Support\ImageSet;
use App\Http\Api\Mobile\Support\Text;
use App\Support\PhoneNumber;
use Illuminate\Support\Collection;

/**
 * Bentuk JSON hotel (KONTRAK-API.md §3.2). Relasi yang dipakai harus sudah dimuat: media; untuk detail juga domains dan
 * content.media.
 */
final class HotelResource
{
    /**
     * Rujukan singkat (HotelRef) di kamar, paket, promo, dan acara.
     *
     * @return array{id: int, name: string}
     */
    public static function ref(Hotel $hotel): array
    {
        return ['id' => $hotel->id, 'name' => $hotel->name];
    }

    /**
     * Kartu hotel di GET /hotels.
     *
     * @param  array{average: float|null, count: int}  $rating
     * @return array<string, mixed>
     */
    public static function summary(Hotel $hotel, array $rating, ?int $priceFrom): array
    {
        return [
            'id' => $hotel->id,
            'code' => $hotel->code,
            'name' => $hotel->name,
            'address' => Text::plain($hotel->address),
            'logo' => ImageSet::first($hotel->imageSet(Hotel::LOGO)),
            'cover_image' => ImageSet::first($hotel->imageSet(Hotel::PHOTO)),
            'rating' => $rating,
            'price_from' => $priceFrom,
        ];
    }

    /**
     * Detail hotel di GET /hotels/{id}: kartunya, ditambah isi beranda situs hotel.
     *
     * @param  array{average: float|null, count: int}  $rating
     * @param  Collection<int, Facility>  $facilities
     * @return array<string, mixed>
     */
    public static function detail(Hotel $hotel, array $rating, ?int $priceFrom, int $roomsCount, Collection $facilities): array
    {
        $content = $hotel->content;

        return self::summary($hotel, $rating, $priceFrom) + [
            'description_title' => Text::trimmed($content?->translated('overview_title')),
            'description' => Text::plain($content?->translated('overview_description')),
            'images' => $content === null ? [] : ImageSet::all($content->imageSet('overview')),
            'facilities' => $facilities->map(static fn (Facility $facility): array => [
                'id' => $facility->id,
                'name' => $facility->name,
                'description' => Text::plain($facility->description),
                'image' => ImageSet::first($facility->imageSet('image')),
            ])->values()->all(),
            'contact' => [
                'phone' => Text::trimmed($hotel->phone),
                'mobile' => Text::trimmed($hotel->mobile_phone),
                // Nomor ponsel hotel juga nomor tombol WhatsApp situs.
                'whatsapp_url' => PhoneNumber::whatsappUrl($hotel->mobile_phone),
                'email' => Text::trimmed($hotel->email),
                'maps_url' => Text::url($hotel->maps_url),
                'website_url' => $hotel->url(),
            ],
            'social_links' => self::socialLinks($hotel),
            'offers_pickup' => $hotel->offers_pickup,
            'rooms_count' => $roomsCount,
        ];
    }

    /**
     * Tautan media sosial yang alamatnya http(s), dalam urutan kaki situs.
     *
     * @return list<array{network: string, url: string, label: string|null}>
     */
    private static function socialLinks(Hotel $hotel): array
    {
        $links = [];
        foreach ($hotel->socialLinks() as $network => $link) {
            $url = Text::url($link['url']);
            if ($url !== null) {
                $links[] = ['network' => $network, 'url' => $url, 'label' => $link['label']];
            }
        }

        return $links;
    }
}
