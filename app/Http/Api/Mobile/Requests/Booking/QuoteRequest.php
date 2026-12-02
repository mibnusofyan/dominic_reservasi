<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Booking;

use App\Domain\Catalog\Room;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use App\Domain\Promotion\PromoCode;
use App\Http\Api\Mobile\Requests\StayRequest;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ErrorCode;
use App\Http\Api\Mobile\Support\HotelScope;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Isian POST /bookings/quote (docs/mobile/KONTRAK-API.md §5.2): kamar, masa menginap (StayRequest), jumlah kamar dan tamu,
 * extrabed, dan kode promo, dengan batas checkout situs. Kamarnya harus aktif dan hotelnya dalam cakupan API (M-03).
 */
class QuoteRequest extends StayRequest
{
    private ?Room $room = null;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'room_id' => ['bail', 'required', 'integer', $this->roomExists(...)],
            'rooms' => ['required', 'integer', 'between:1,'.config('booking.max_rooms')],
            'guests' => ['required', 'integer', 'between:1,'.config('booking.max_guests')],
            'extrabeds' => ['nullable', 'integer', 'between:0,'.config('booking.max_extrabeds')],
            'promo_code' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function member(): Member
    {
        $member = $this->user('mobile');

        return $member instanceof Member ? $member : throw new ApiError(ErrorCode::Unauthenticated);
    }

    /**
     * Kamar yang sudah divalidasi, dengan hotel dan gambarnya.
     */
    public function room(): Room
    {
        return $this->find($this->validated('room_id')) ?? throw new ApiError(ErrorCode::NotFound);
    }

    public function stay(int $rooms = 1, int $guests = 1): Stay
    {
        return parent::stay((int) $this->validated('rooms'), (int) $this->validated('guests'));
    }

    public function extrabeds(): int
    {
        return (int) ($this->validated('extrabeds') ?? 0);
    }

    /**
     * Kode promo dalam bentuk baku, atau null bila tidak diisi.
     */
    public function promoCode(): ?string
    {
        return PromoCode::normalize($this->validated('promo_code'));
    }

    private function roomExists(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->find($value) === null) {
            $fail(__('mobile.validation.room_unknown'));
        }
    }

    private function find(mixed $id): ?Room
    {
        $id = filter_var($id, FILTER_VALIDATE_INT);

        if ($id === false) {
            return null;
        }

        if ($this->room?->id !== $id) {
            $this->room = Room::query()
                ->whereKey($id)
                ->where('is_active', true)
                ->whereIn('hotel_id', app(HotelScope::class)->ids())
                ->with(['hotel', 'media'])
                ->first();
        }

        return $this->room;
    }
}
