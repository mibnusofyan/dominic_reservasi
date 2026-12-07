<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Hotel\Hotel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Kamar sebuah hotel untuk ditampilkan di situs, beserta harga malam yang diminta.
 *
 * Ini katalog, bukan pencarian ketersediaan: kamar tetap tampil walau jatahnya habis.
 * Pemeriksaan ketersediaan dilakukan saat pemesanan.
 *
 * Setiap kamar membawa gambar, jenis kamar, dan dua atribut:
 * - "night_priced": apakah malam itu punya harga. Malam tanpa tarif atau berharga 0 (tidak dijual) tidak bisa dipesan.
 * - "nightly_price": harga malam itu bila ada, selain itu harga bawaan kamar. Situs menyebut harga bawaan itu
 *   "harga normal", bukan harga malam itu.
 */
final class RoomListing
{
    /**
     * Kamar aktif sebuah hotel menurut urutannya.
     *
     * @return Collection<int, Room>
     */
    public function forHotel(Hotel $hotel, CarbonInterface $night, ?int $limit = null): Collection
    {
        return $this->withNightlyPrice(
            $this->query($hotel, $night)->when($limit !== null, fn (Builder $query) => $query->limit((int) $limit))->get(),
        );
    }

    /**
     * Kamar aktif untuk pencarian ketersediaan: milik satu hotel, atau milik semua hotel aktif bila hotel tidak
     * disebut. Urut menurut hotel, lalu urutan kamar. Harga dan sisa kamar dihitung oleh AvailabilitySearch.
     *
     * @return Collection<int, Room>
     */
    public function searchable(?Hotel $hotel = null): Collection
    {
        $query = Room::query()->where('is_active', true)->with(['media', 'roomType', 'hotel.domains']);

        if ($hotel !== null) {
            $query->where('hotel_id', $hotel->id);
        } else {
            $query->whereHas('hotel', fn (Builder $hotels) => $hotels->where('is_active', true));
        }

        return $query->orderBy('hotel_id')->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Satu kamar aktif milik hotel itu, atau null bila tidak ada, milik hotel lain, nonaktif, atau dihapus.
     */
    public function find(Hotel $hotel, int $roomId, CarbonInterface $night): ?Room
    {
        $room = $this->query($hotel, $night)->whereKey($roomId)->first();

        if ($room !== null) {
            $this->withNightlyPrice(new Collection([$room]));
        }

        return $room;
    }

    /**
     * @return Builder<Room>
     */
    private function query(Hotel $hotel, CarbonInterface $night): Builder
    {
        return Room::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->with(['media', 'roomType', 'rates' => fn ($query) => $query->whereDate('date', $night->toDateString())])
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * @param  Collection<int, Room>  $rooms
     * @return Collection<int, Room>
     */
    private function withNightlyPrice(Collection $rooms): Collection
    {
        foreach ($rooms as $room) {
            $rate = $room->rates->first();
            $priced = $rate !== null && $rate->price > 0;
            $room->setAttribute('night_priced', $priced);
            $room->setAttribute('nightly_price', $priced ? $rate->price : $room->base_price);
        }

        return $rooms;
    }
}
