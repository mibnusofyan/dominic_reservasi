<?php

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Booking\BookingStatus;
use App\Domain\Member\ReviewStatus;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Promotion\PromoCodeState;

/**
 * Label dan warna status di panel admin, yang hanya berbahasa Indonesia.
 */
final class StatusBadge
{
    /**
     * @return array{string, string} label dan warna lencana
     */
    public static function booking(BookingStatus $status): array
    {
        return match ($status) {
            BookingStatus::Pending => ['Menunggu bayar', 'amber'],
            BookingStatus::Paid => ['Lunas', 'green'],
            BookingStatus::Expired => ['Kedaluwarsa', 'slate'],
            BookingStatus::Failed => ['Gagal', 'red'],
            BookingStatus::Cancelled => ['Dibatalkan', 'red'],
        };
    }

    /**
     * @return array{string, string} label dan warna lencana
     */
    public static function payment(PaymentStatus $status): array
    {
        return match ($status) {
            PaymentStatus::Pending => ['Menunggu', 'amber'],
            PaymentStatus::Paid => ['Lunas', 'green'],
            PaymentStatus::Expired => ['Kedaluwarsa', 'slate'],
            PaymentStatus::Failed => ['Gagal', 'red'],
        };
    }

    /**
     * @return array{string, string} label dan warna lencana
     */
    public static function promoCode(PromoCodeState $state): array
    {
        return match ($state) {
            PromoCodeState::Running => ['Berlaku', 'green'],
            PromoCodeState::NotStarted => ['Belum berlaku', 'amber'],
            PromoCodeState::QuotaReached => ['Kuota habis', 'red'],
            PromoCodeState::Ended => ['Berakhir', 'slate'],
            PromoCodeState::Inactive => ['Nonaktif', 'slate'],
        };
    }

    /**
     * @return array{string, string} label dan warna lencana
     */
    public static function review(ReviewStatus $status): array
    {
        return match ($status) {
            ReviewStatus::Pending => ['Menunggu moderasi', 'amber'],
            ReviewStatus::Published => ['Tampil', 'green'],
            ReviewStatus::Hidden => ['Disembunyikan', 'slate'],
        };
    }
}
