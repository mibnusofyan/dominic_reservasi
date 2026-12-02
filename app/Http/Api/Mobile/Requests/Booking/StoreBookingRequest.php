<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Booking;

use App\Domain\Booking\PickupPoint;
use App\Domain\Member\Member;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Isian POST /bookings (docs/mobile/KONTRAK-API.md §5.3): isian quote ditambah tagihan yang ditampilkan dan data tamu,
 * dengan aturan formulir checkout situs (CheckoutRequest). Harganya tetap dihitung ulang server saat booking dibuat.
 */
final class StoreBookingRequest extends QuoteRequest
{
    protected function prepareForValidation(): void
    {
        $request = $this->text('special_request');

        $this->merge([
            'guest_name' => $this->text('guest_name'),
            'phone' => $this->text('phone'),
            'special_request' => $request === '' ? null : $request,
            'pickup_point' => $this->input('pickup_point') ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'expected_amount' => ['required', 'integer', 'min:0'],
            'guest_name' => ['required', 'string', 'max:150'],
            // Telepon wajib sebelum booking, minimal 11 digit seperti checkout situs (matriks fitur B-08).
            'phone' => ['bail', 'required', 'string', 'max:20', 'regex:'.Member::PHONE_PATTERN, $this->phoneDigits(...)],
            'pickup_point' => ['nullable', Rule::enum(PickupPoint::class)],
            'special_request' => ['nullable', 'string', 'max:'.config('booking.max_special_request')],
        ];
    }

    public function expectedAmount(): int
    {
        return (int) $this->validated('expected_amount');
    }

    public function guestName(): string
    {
        return (string) $this->validated('guest_name');
    }

    public function phone(): string
    {
        return (string) $this->validated('phone');
    }

    public function pickupPoint(): ?PickupPoint
    {
        return PickupPoint::tryFrom((string) $this->validated('pickup_point'));
    }

    public function specialRequest(): ?string
    {
        $value = $this->validated('special_request');

        return is_string($value) ? $value : null;
    }

    private function phoneDigits(string $attribute, mixed $value, Closure $fail): void
    {
        if (preg_match_all('/\d/', (string) $value) < 11) {
            $fail(__('mobile.validation.phone_digits'));
        }
    }

    /**
     * Teks tanpa spasi di awal dan akhir; selain teks dibiarkan, supaya ditolak aturan string.
     */
    private function text(string $key): mixed
    {
        $value = $this->input($key);

        return is_string($value) ? trim($value) : $value;
    }
}
