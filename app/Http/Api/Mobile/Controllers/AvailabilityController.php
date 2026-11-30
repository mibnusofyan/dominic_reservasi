<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomListing;
use App\Domain\Inventory\AvailabilitySearch;
use App\Http\Api\Mobile\Requests\AvailabilityRequest;
use App\Http\Api\Mobile\Resources\RoomResource;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\HotelScope;
use Illuminate\Http\JsonResponse;

/**
 * Ketersediaan dan harga kamar untuk satu masa menginap (KONTRAK-API.md §3.5). Alurnya sama dengan pencarian situs
 * (RoomListing::searchable → AvailabilitySearch::forRooms → SearchOrder::apply), jadi status, sisa, dan subtotalnya sama
 * dengan yang dilihat tamu di situs untuk masa menginap yang sama.
 */
final class AvailabilityController
{
    public function __invoke(AvailabilityRequest $request, HotelScope $scope, RoomListing $rooms, AvailabilitySearch $search): JsonResponse
    {
        $stay = $request->stay();
        $order = $request->order();
        $hotelId = $request->hotelId();

        if ($hotelId === null) {
            // Semua hotel aktif seperti pencarian situs grup, dibatasi ke cakupan aplikasi. Situs juga menyembunyikan hotel
            // tanpa domain, karena kamarnya tidak bisa ditautkan; aplikasi tidak memerlukan tautan.
            $inScope = $scope->ids();
            $candidates = $rooms->searchable()->filter(fn (Room $room): bool => in_array($room->hotel_id, $inScope, true))->values();
        } else {
            $candidates = $rooms->searchable($scope->find($hotelId));
        }

        $results = $order->apply($search->forRooms($candidates, $stay));

        return ApiResponse::ok($results->map(RoomResource::availability(...))->all(), [
            'hotel_id' => $hotelId,
            'check_in' => $stay->checkIn->toDateString(),
            'check_out' => $stay->checkOut()->toDateString(),
            'nights' => $stay->nights,
            'rooms' => $stay->rooms,
            'guests' => $stay->guests,
            'sort' => $order->value,
        ]);
    }
}
