<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use Carbon\CarbonInterface;

/**
 * Keadaan kode promo untuk panel admin. Diperiksa dengan urutan yang sama seperti saat checkout (Discounts::promo()),
 * jadi keadaan yang tampil sama dengan jawaban yang diterima tamu.
 */
enum PromoCodeState: string
{
    case Inactive = 'inactive';
    case NotStarted = 'not_started';
    case Ended = 'ended';
    case QuotaReached = 'quota_reached';
    case Running = 'running';

    /**
     * @param  int  $uses  pemakaian oleh booking yang masih menunggu atau lunas (PromoCode::holdingUses())
     */
    public static function of(PromoCode $code, int $uses, CarbonInterface $today): self
    {
        return match (true) {
            ! $code->is_active => self::Inactive,
            $today->lt($code->starts_on) => self::NotStarted,
            $today->gt($code->ends_on) => self::Ended,
            $code->quota !== null && $uses >= $code->quota => self::QuotaReached,
            default => self::Running,
        };
    }
}
