<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Biaya admin dan batas bayar sebuah hotel, dari akun Doku yang aktif (matriks fitur C-12). Akun khusus hotel
 * didahulukan daripada akun untuk semua hotel; tanpa akun aktif, biaya 0 dan batas bayar bawaan.
 */
final readonly class PaymentTerms
{
    public function __construct(public int $fee, public int $dueMinutes) {}

    public static function forHotel(int $hotelId): self
    {
        $account = PaymentAccount::query()
            ->where('gateway', GatewayCode::Doku)
            ->where('is_active', true)
            ->where(fn ($query) => $query->where('hotel_id', $hotelId)->orWhereNull('hotel_id'))
            ->orderByRaw('hotel_id IS NULL')
            ->first(['id', 'hotel_id', 'fee', 'due_minutes']);

        return $account === null
            ? new self(0, (int) config('payment.default_due_minutes'))
            : new self($account->fee, $account->due_minutes);
    }
}
