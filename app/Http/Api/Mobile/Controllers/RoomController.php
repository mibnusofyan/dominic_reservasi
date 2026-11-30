<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomListing;
use App\Http\Api\Mobile\Requests\HotelFilterRequest;
use App\Http\Api\Mobile\Resources\RoomResource;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\ErrorCode;
use App\Http\Api\Mobile\Support\HotelScope;
use Illuminate\Http\JsonResponse;

/**
 * Katalog kamar (KONTRAK-API.md §3.3–§3.4), dari RoomListing seperti daftar kamar situs: kamar aktif dengan harga malam
 * ini, tetap tampil walau jatahnya habis. Ketersediaan untuk masa menginap ada di GET /availability.
 */
final class RoomController
{
    public function __construct(
        private readonly HotelScope $scope,
        private readonly RoomListing $rooms,
    ) {}

    /**
     * Kamar satu hotel, atau kamar semua hotel dalam cakupan, urut hotel lalu urutan kamar.
     */
    public function index(HotelFilterRequest $request): JsonResponse
    {
        $hotelId = $request->hotelId();
        $hotels = $hotelId === null ? $this->scope->hotels() : collect([$this->scope->find($hotelId)]);

        $data = [];
        foreach ($hotels as $hotel) {
            foreach ($this->rooms->forHotel($hotel, today()) as $room) {
                $data[] = RoomResource::catalog($room->setRelation('hotel', $hotel));
            }
        }

        return ApiResponse::ok($data);
    }

    public function show(int $room): JsonResponse
    {
        $hotelId = Room::query()->whereKey($room)->value('hotel_id');
        $hotel = $hotelId === null ? null : $this->scope->find((int) $hotelId);
        $model = $hotel === null ? null : $this->rooms->find($hotel, $room, today());

        if ($hotel === null || $model === null) {
            throw new ApiError(ErrorCode::NotFound);
        }

        return ApiResponse::ok(RoomResource::detail($model->setRelation('hotel', $hotel)));
    }
}
