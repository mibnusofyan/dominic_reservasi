<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Payment\Payment;
use Illuminate\Support\Facades\URL;

/**
 * Alamat halaman untuk booking aplikasi mobile (docs/mobile/KONTRAK-API.md §5.4–§5.5). Halamannya dilayani di host mana
 * pun tanpa sesi situs dan dibuka di browser HP, jadi alamatnya diawali alamat situs untuk aplikasi (config
 * mobile.site_url), bukan host permintaan.
 */
final class AppLinks
{
    /** Masa berlaku alamat invoice. */
    public const int INVOICE_MINUTES = 30;

    /**
     * Tujuan kembali setelah membayar (keputusan M-09): halaman yang membuka aplikasi di booking ini. Pelunasannya tetap
     * dari notifikasi Doku atau cek status, bukan dari kembalinya tamu ke halaman ini.
     */
    public static function returnUrl(Booking $booking): string
    {
        return self::base().route('mobile.return', ['code' => $booking->code], false);
    }

    /**
     * Halaman bayar tiruan untuk lokal dan tes. Bertanda tangan dan berlaku sampai batas bayar tagihannya, karena dibuka
     * tanpa masuk ke situs.
     */
    public static function fakePaymentUrl(Payment $payment): string
    {
        return self::base().URL::temporarySignedRoute(
            'mobile.payments.fake.show',
            $payment->expires_at ?? now()->addHour(),
            ['invoice' => (string) $payment->invoice_number],
            absolute: false,
        );
    }

    /**
     * Invoice PDF booking lunas untuk dibuka di browser HP, yang tidak membawa token aplikasi. Bertanda tangan dan berlaku
     * sebentar, seperti tautan invoice di email situs; aplikasi meminta alamat baru setiap membuka detail booking.
     */
    public static function invoiceUrl(Booking $booking): string
    {
        return self::base().URL::temporarySignedRoute(
            'mobile.invoice',
            now()->addMinutes(self::INVOICE_MINUTES),
            ['code' => $booking->code],
            absolute: false,
        );
    }

    private static function base(): string
    {
        return rtrim((string) config('mobile.site_url'), '/');
    }
}
