<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Booking\PickupPoint;
use App\Domain\Inventory\Stay;
use App\Domain\Member\Member;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formulir checkout. Masa menginap, kamar, dan tagihan yang ditampilkan dikirim ulang; harganya tetap dihitung ulang
 * di server saat booking dibuat.
 */
final class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $request = trim((string) $this->input('special_request'));

        $this->merge([
            'guest_name' => trim((string) $this->input('guest_name')),
            'phone' => trim((string) $this->input('phone')),
            'special_request' => $request === '' ? null : $request,
            'pickup_point' => $this->input('pickup_point') ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'room' => ['required', 'integer'],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'nights' => ['required', 'integer', 'between:1,'.config('booking.max_nights')],
            'guests' => ['required', 'integer', 'between:1,'.config('booking.max_guests')],
            'rooms' => ['required', 'integer', 'between:1,'.config('booking.max_rooms')],
            'extrabeds' => ['required', 'integer', 'between:0,'.config('booking.max_extrabeds')],
            'pickup_point' => ['nullable', Rule::enum(PickupPoint::class)],
            'special_request' => ['nullable', 'string', 'max:'.config('booking.max_special_request')],
            'guest_name' => ['required', 'string', 'max:150'],
            // Telepon wajib sebelum booking, minimal 11 digit seperti sistem lama (matriks fitur B-08).
            'phone' => ['required', 'string', 'max:20', 'regex:'.Member::PHONE_PATTERN,
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (preg_match_all('/\d/', (string) $value) < 11) {
                        $fail(__('site.checkout.phone_digits'));
                    }
                },
            ],
            'expected_amount' => ['required', 'integer', 'min:0'],
            'promo_code' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            // Halaman checkout yang dibuka sejak kemarin: tanggalnya sudah lewat.
            'check_in.after_or_equal' => __('site.checkout.date_passed'),
        ];
    }

    public function stay(): Stay
    {
        // Formatnya sudah diperiksa date_format:Y-m-d.
        $checkIn = CarbonImmutable::parse((string) $this->validated('check_in'));

        return new Stay($checkIn, (int) $this->validated('nights'), (int) $this->validated('rooms'), (int) $this->validated('guests'));
    }
}
