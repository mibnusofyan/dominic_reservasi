<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests;

use App\Http\Api\Mobile\Support\HotelScope;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Daftar yang bisa dibatasi ke satu hotel lewat ?hotel_id (kamar, paket, promo, acara).
 */
final class HotelFilterRequest extends MobileRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['hotel_id' => app(HotelScope::class)->rule()];
    }

    /**
     * Hotel yang diminta, atau null untuk semua hotel dalam cakupan.
     */
    public function hotelId(): ?int
    {
        $id = $this->validated('hotel_id');

        return $id === null ? null : (int) $id;
    }
}
