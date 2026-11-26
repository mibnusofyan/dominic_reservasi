<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

use App\Domain\Booking\Booking;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentAccount;

/**
 * Kredensial Doku yang dipakai (config/payment.php). Di produksi dari akun pembayaran di database: akun khusus hotel
 * didahulukan untuk tagihan baru, dan tagihan lama tetap memakai akun yang membuatnya. Di luar produksi selalu dari
 * .env (sandbox) dan tidak pernah ke API Doku produksi, karena salinan database produksi di lokal dan staging memuat akun
 * Doku produksi.
 */
final class DokuAccounts
{
    public const string PRODUCTION_HOST = 'api.doku.com';

    /**
     * Kredensial untuk tagihan baru sebuah hotel.
     */
    public function forHotel(int $hotelId): ?DokuCredentials
    {
        if (! app()->isProduction()) {
            return $this->sandbox();
        }

        $account = PaymentAccount::activeDokuFor($hotelId);

        return $account === null ? null : self::fromAccount($account);
    }

    /**
     * Kredensial untuk cek status sebuah tagihan: akun yang membuatnya, walau akun itu sudah dinonaktifkan, karena
     * tagihannya bisa masih dibayar. Tagihan dari sistem lama tidak mencatat akunnya; tagihan itu dibuat dengan akun
     * Doku hasil impor, jadi memakai akun aktif hotelnya.
     */
    public function forPayment(Payment $payment): ?DokuCredentials
    {
        if (! app()->isProduction()) {
            return $this->sandbox();
        }

        if ($payment->payment_account_id !== null) {
            $account = PaymentAccount::query()->find($payment->payment_account_id);

            return $account === null ? null : self::fromAccount($account);
        }

        $hotelId = Booking::query()->whereKey($payment->booking_id)->value('hotel_id');

        return is_numeric($hotelId) ? $this->forHotel((int) $hotelId) : null;
    }

    /**
     * Kredensial pemilik Client-Id sebuah notifikasi, untuk memeriksa tanda tangannya. Akun yang sudah dinonaktifkan
     * tetap dikenali, karena tagihannya bisa masih dibayar.
     */
    public function forClientId(string $clientId): ?DokuCredentials
    {
        if (! app()->isProduction()) {
            $sandbox = $this->sandbox();

            return $sandbox !== null && hash_equals($sandbox->clientId, $clientId) ? $sandbox : null;
        }

        // Client ID tersimpan terenkripsi, jadi dicocokkan setelah dibaca; akunnya hanya beberapa.
        foreach (PaymentAccount::query()->where('gateway', GatewayCode::Doku)->orderBy('id')->get() as $account) {
            if (hash_equals($account->client_id, $clientId)) {
                return self::fromAccount($account);
            }
        }

        return null;
    }

    /**
     * Apakah alamat API di config/payment.php adalah API Doku produksi.
     */
    public static function usesProductionHost(): bool
    {
        return strtolower((string) parse_url((string) config('payment.doku.base_url'), PHP_URL_HOST)) === self::PRODUCTION_HOST;
    }

    private function sandbox(): ?DokuCredentials
    {
        $clientId = config('payment.doku.client_id');
        $secretKey = config('payment.doku.secret_key');

        if (self::usesProductionHost() || ! is_string($clientId) || $clientId === '' || ! is_string($secretKey) || $secretKey === '') {
            return null;
        }

        return new DokuCredentials($clientId, $secretKey);
    }

    private static function fromAccount(PaymentAccount $account): DokuCredentials
    {
        return new DokuCredentials($account->client_id, $account->secret_key, $account->id);
    }
}
