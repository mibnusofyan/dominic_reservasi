<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Hotel\Hotel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Daftar kamar sebuah hotel untuk ditampilkan di situs, beserta harga malam yang diminta.
 *
 * Ini daftar katalog, bukan pencarian ketersediaan: kamar tetap tampil walau jatahnya habis.
 * Pemeriksaan ketersediaan dilakukan saat pemesanan.
 */
final class RoomListing
{
    /**
     * Kamar aktif sebuah hotel menurut urutannya. Setiap kamar membawa gambar, jenis kamar,
     * dan atribut "nightly_price": harga malam itu bila ada, selain itu harga bawaan kamar.
     *
     * @return Collection<int, Room>
     */
    public function forHotel(Hotel $hotel, CarbonInterface $night, ?int $limit = null): Collection
    {
        $rooms = Room::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->with(['media', 'roomType', 'rates' => fn ($query) => $query->whereDate('date', $night->toDateString())])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->when($limit !== null, fn ($query) => $query->limit($limit))
            ->get();

        foreach ($rooms as $room) {
            $rate = $room->rates->first();
            $room->setAttribute('nightly_price', $rate !== null && $rate->price > 0 ? $rate->price : $room->base_price);
        }

        return $rooms;
    }
}
