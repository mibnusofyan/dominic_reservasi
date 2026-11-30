<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests;

use App\Domain\Inventory\SearchOrder;
use App\Domain\Inventory\Stay;
use App\Http\Api\Mobile\Support\HotelScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Pencarian kamar GET /availability: masa menginap (StayRequest), jumlah kamar dan tamu dengan batas checkout situs,
 * urutan hasil, dan hotel (opsional).
 */
final class AvailabilityRequest extends StayRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'rooms' => ['required', 'integer', 'between:1,'.config('booking.max_rooms')],
            'guests' => ['required', 'integer', 'between:1,'.config('booking.max_guests')],
            'sort' => ['nullable', Rule::enum(SearchOrder::class)],
            'hotel_id' => app(HotelScope::class)->rule(),
        ];
    }

    public function stay(int $rooms = 1, int $guests = 1): Stay
    {
        return parent::stay((int) $this->validated('rooms'), (int) $this->validated('guests'));
    }

    public function order(): SearchOrder
    {
        return SearchOrder::tryFrom((string) $this->validated('sort')) ?? SearchOrder::Recommended;
    }

    public function hotelId(): ?int
    {
        $id = $this->validated('hotel_id');

        return $id === null ? null : (int) $id;
    }
}
