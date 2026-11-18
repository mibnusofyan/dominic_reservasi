<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

/**
 * Hasil pemeriksaan kode promo untuk satu booking.
 */
final readonly class PromoCheck
{
    /**
     * @param  string|null  $code  kode dalam bentuk baku, atau null bila tamu tidak memasukkan kode
     * @param  string|null  $problem  alasan kode tidak bisa dipakai: not_found, wrong_hotel, not_started, ended,
     *                                min_spend, quota_reached, already_used, too_large; null bila bisa dipakai
     * @param  int  $amount  potongan bila kode bisa dipakai
     */
    public function __construct(
        public ?string $code,
        public ?PromoCode $promo,
        public ?string $problem,
        public int $amount,
    ) {}

    public static function none(): self
    {
        return new self(null, null, null, 0);
    }

    public function requested(): bool
    {
        return $this->code !== null;
    }

    public function isValid(): bool
    {
        return $this->code !== null && $this->promo !== null && $this->problem === null;
    }
}
