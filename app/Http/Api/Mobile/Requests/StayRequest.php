<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests;

use App\Domain\Inventory\Stay;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Masa menginap dari ?check_in&check_out (GET /hotels/{id}/extrabed). Aturannya sama dengan checkout situs: check-in
 * hari ini atau sesudahnya, dan paling lama config booking.max_nights malam.
 */
class StayRequest extends MobileRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in', $this->maxNights(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'check_in.after_or_equal' => __('mobile.validation.check_in_past'),
            'check_out.after' => __('mobile.validation.check_out_order'),
        ];
    }

    /**
     * Masa menginap yang sudah divalidasi. Extrabed dihitung per booking, jadi jumlah kamar dan tamunya tidak dipakai.
     */
    public function stay(int $rooms = 1, int $guests = 1): Stay
    {
        // Formatnya sudah diperiksa date_format:Y-m-d.
        $checkIn = CarbonImmutable::parse((string) $this->validated('check_in'));
        $checkOut = CarbonImmutable::parse((string) $this->validated('check_out'));

        return new Stay($checkIn, (int) $checkIn->diffInDays($checkOut), $rooms, $guests);
    }

    private function maxNights(string $attribute, mixed $value, Closure $fail): void
    {
        $checkIn = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('check_in'));
        $checkOut = CarbonImmutable::createFromFormat('!Y-m-d', (string) $value);
        $max = (int) config('booking.max_nights');

        if ($checkIn instanceof CarbonImmutable && $checkOut instanceof CarbonImmutable && $checkIn->diffInDays($checkOut) > $max) {
            $fail(__('mobile.validation.max_nights', ['max' => $max]));
        }
    }
}
