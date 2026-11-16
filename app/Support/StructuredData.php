<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Hotel\Hotel;
use Illuminate\Support\Collection;

/**
 * Data terstruktur schema.org (JSON-LD) untuk mesin pencari.
 */
final class StructuredData
{
    /**
     * @return array<string, mixed>
     */
    public static function hotel(Hotel $hotel, ?string $description, ?string $image): array
    {
        $url = $hotel->url() ?? url('/');
        $sameAs = array_values(array_filter(array_map(
            static fn (array $link): ?string => $link['url'] ?? null,
            $hotel->social_links ?? [],
        )));

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Hotel',
            '@id' => $url.'#hotel',
            'name' => $hotel->name,
            'url' => $url,
            'description' => $description,
            'image' => $image,
            'logo' => self::absolute($hotel->imageUrl('logo')),
            'telephone' => $hotel->phone,
            'email' => $hotel->email,
            'address' => $hotel->address === null ? null : [
                '@type' => 'PostalAddress',
                'streetAddress' => $hotel->address,
                'addressCountry' => 'ID',
            ],
            'hasMap' => $hotel->maps_url,
            'sameAs' => $sameAs === [] ? null : $sameAs,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * Situs grup beserta hotel-hotelnya.
     *
     * @param  Collection<int, Hotel>  $hotels
     * @return array<string, mixed>
     */
    public static function organization(string $name, Collection $hotels): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $name,
            'url' => url('/'),
            'subOrganization' => $hotels->map(static fn (Hotel $hotel): array => array_filter([
                '@type' => 'Hotel',
                'name' => $hotel->name,
                'url' => $hotel->url(),
                'address' => $hotel->address,
            ]))->values()->all(),
        ];
    }

    /**
     * Jejak lokasi halaman. $items: label => alamat; butir terakhir adalah halaman ini.
     *
     * @param  array<string, string|null>  $items
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $items): array
    {
        $list = [__('site.nav.home') => route('home')] + $items;
        $position = 0;

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(static function (string $label, ?string $url) use (&$position): array {
                return [
                    '@type' => 'ListItem',
                    'position' => ++$position,
                    'name' => $label,
                    'item' => $url ?? Seo::canonicalUrl(),
                ];
            }, array_keys($list), array_values($list)),
        ];
    }

    /**
     * Alamat gambar dari pustaka media berbentuk relatif (/storage/...); mesin pencari butuh alamat lengkap.
     */
    public static function absolute(?string $url): ?string
    {
        return $url === null ? null : url($url);
    }
}
