<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Catalog\CatalogItem;
use App\Domain\Catalog\Event;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Http\Api\Mobile\Requests\HotelFilterRequest;
use App\Http\Api\Mobile\Resources\ContentResource;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\ErrorCode;
use App\Http\Api\Mobile\Support\HotelScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Paket, promo, dan acara hotel (KONTRAK-API.md §3.9–§3.10), dengan urutan yang sama seperti halaman situs. Isi milik
 * hotel di luar cakupan dijawab 404.
 */
final class CatalogController
{
    public function __construct(private readonly HotelScope $scope) {}

    public function packages(HotelFilterRequest $request): JsonResponse
    {
        return $this->offers(Package::query(), $request);
    }

    public function package(int $package): JsonResponse
    {
        return $this->offer(Package::query(), $package);
    }

    /**
     * Promo yang ditampilkan hotel, bukan kode promo.
     */
    public function promos(HotelFilterRequest $request): JsonResponse
    {
        return $this->offers(Promo::query(), $request);
    }

    public function promo(int $promo): JsonResponse
    {
        return $this->offer(Promo::query(), $promo);
    }

    /**
     * Acara dan berita, seperti halaman acara situs: yang tanggal mulainya paling baru lebih dulu, yang tanpa tanggal di
     * akhir, termasuk acara yang sudah lewat.
     */
    public function events(HotelFilterRequest $request): JsonResponse
    {
        $events = Event::query()
            ->whereIn('hotel_id', $this->hotelIds($request))
            ->with(['media', 'hotel'])
            ->orderByRaw('starts_on IS NULL')
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get();

        return ApiResponse::ok($events->map(ContentResource::event(...))->values()->all());
    }

    public function event(int $event): JsonResponse
    {
        $model = Event::query()->whereIn('hotel_id', $this->scope->query()->select('id'))->with(['media', 'hotel'])->whereKey($event)->first();

        return ApiResponse::ok(ContentResource::event($model ?? throw new ApiError(ErrorCode::NotFound)));
    }

    /**
     * @template TItem of CatalogItem
     *
     * @param  Builder<TItem>  $query
     */
    private function offers(Builder $query, HotelFilterRequest $request): JsonResponse
    {
        $items = $query
            ->whereIn('hotel_id', $this->hotelIds($request))
            ->with(['media', 'hotel'])
            ->orderBy('hotel_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return ApiResponse::ok($items->map(ContentResource::offer(...))->values()->all());
    }

    /**
     * @template TItem of CatalogItem
     *
     * @param  Builder<TItem>  $query
     */
    private function offer(Builder $query, int $id): JsonResponse
    {
        $item = $query->whereIn('hotel_id', $this->scope->query()->select('id'))->with(['media', 'hotel'])->whereKey($id)->first();

        return ApiResponse::ok(ContentResource::offer($item ?? throw new ApiError(ErrorCode::NotFound)));
    }

    /**
     * Hotel yang diminta lewat ?hotel_id, atau semua hotel dalam cakupan.
     *
     * @return list<int>
     */
    private function hotelIds(HotelFilterRequest $request): array
    {
        $hotelId = $request->hotelId();

        return $hotelId === null ? $this->scope->ids() : [$hotelId];
    }
}
