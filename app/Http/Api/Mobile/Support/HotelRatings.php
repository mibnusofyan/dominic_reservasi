<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;

/**
 * Ringkasan ulasan per hotel (RatingSummary, KONTRAK-API.md §3.1): hanya ulasan yang sudah ditampilkan staf, sama dengan
 * ulasan di beranda situs.
 */
final class HotelRatings
{
    /**
     * @param  array<int>  $hotelIds
     * @return array<int, array{average: float|null, count: int}> per id hotel; hotel tanpa ulasan bernilai average null
     */
    public static function for(array $hotelIds): array
    {
        $ratings = array_fill_keys($hotelIds, ['average' => null, 'count' => 0]);

        if ($hotelIds === []) {
            return $ratings;
        }

        $rows = Review::query()
            ->whereIn('hotel_id', $hotelIds)
            ->where('status', ReviewStatus::Published)
            ->groupBy('hotel_id')
            ->selectRaw('hotel_id, COUNT(*) AS review_count, AVG(rating) AS average_rating')
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $ratings[(int) $row->hotel_id] = [
                'average' => round((float) $row->average_rating, 1),
                'count' => (int) $row->review_count,
            ];
        }

        return $ratings;
    }
}
