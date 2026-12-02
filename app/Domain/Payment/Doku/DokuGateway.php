<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

use App\Domain\Booking\AppLinks;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingNotifier;
use App\Domain\Booking\BookingSource;
use App\Domain\Payment\Checkout;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentGateway;
use App\Domain\Payment\PaymentLogType;
use App\Domain\Payment\PaymentUnavailable;
use App\Support\PhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;

/**
 * Halaman bayar Doku Checkout (POST /checkout/v1/payment) untuk satu tagihan. Setelah membayar, tamu kembali ke halaman
 * status bookingnya; pelunasannya datang dari notifikasi Doku atau cek status (DokuPayments), bukan dari kembalinya tamu.
 */
final class DokuGateway implements PaymentGateway
{
    public const string CHECKOUT_PATH = '/checkout/v1/payment';

    public function __construct(
        private readonly DokuAccounts $accounts,
        private readonly DokuClient $client,
        private readonly BookingNotifier $notifier,
    ) {}

    public function code(): GatewayCode
    {
        return GatewayCode::Doku;
    }

    public function isConfigured(int $hotelId): bool
    {
        return $this->accounts->forHotel($hotelId) !== null;
    }

    public function createCheckout(Payment $payment, Booking $booking): Checkout
    {
        $credentials = $this->accounts->forHotel($booking->hotel_id) ?? throw new PaymentUnavailable('Akun Doku belum diatur.');
        $body = $this->body($payment, $booking);

        try {
            $response = $this->client->post($credentials, self::CHECKOUT_PATH, $body);
        } catch (ConnectionException $exception) {
            DokuLog::write($payment, PaymentLogType::Create, $body, null, null);

            throw new PaymentUnavailable('Doku tidak dapat dihubungi.', previous: $exception);
        }

        $json = $response->json();
        $answer = is_array($json) ? $json : [];
        DokuLog::write($payment, PaymentLogType::Create, $body, $answer, $response->status());

        $url = data_get($answer, 'response.payment.url');

        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new PaymentUnavailable('Doku tidak membuat halaman bayar (HTTP '.$response->status().').');
        }

        return new Checkout($url, accountId: $credentials->accountId);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Payment $payment, Booking $booking): array
    {
        $booking->loadMissing(['hotel', 'rooms']);
        $statusUrl = $this->notifier->statusUrl($booking);
        $room = $booking->rooms->first();

        $body = [
            'order' => [
                'amount' => $payment->amount,
                'invoice_number' => (string) $payment->invoice_number,
                'currency' => 'IDR',
                // Tombol kembali dan pengalihan setelah bayar menuju halaman status booking di situs hotelnya. Booking
                // aplikasi mobile kembali ke halaman yang membuka aplikasinya (keputusan M-09).
                'callback_url' => $booking->source === BookingSource::Mobile ? AppLinks::returnUrl($booking) : $statusUrl,
                'auto_redirect' => true,
                'language' => $booking->locale === 'en' ? 'EN' : 'ID',
                // Sebagian kanal (misalnya paylater) mewajibkan rincian barang yang jumlahnya sama dengan tagihan.
                'line_items' => [[
                    'name' => self::itemName($booking->hotel->name.' '.$room?->room_name, $booking->code),
                    'price' => $payment->amount,
                    'quantity' => 1,
                ]],
            ],
            'payment' => ['payment_due_date' => self::dueMinutes($payment)],
        ];

        // Isian halaman bayar Doku, supaya tamu tidak menulis ulang datanya. Nilai yang tidak memenuhi format Doku
        // dilewati, karena Doku menolak seluruh tagihan bila satu isian salah.
        $phone = PhoneNumber::international($booking->guest_phone);
        $customer = array_filter([
            'name' => self::customerName($booking->guest_name),
            'email' => $booking->guest_email !== null && mb_strlen($booking->guest_email) <= 128 ? $booking->guest_email : null,
            'phone' => $phone !== null && strlen($phone) <= 16 ? $phone : null,
        ], static fn (?string $value): bool => $value !== null && $value !== '');

        return $customer === [] ? $body : $body + ['customer' => $customer];
    }

    /**
     * Batas bayar di Doku dalam menit, sedikit lebih awal daripada batas booking: Doku menutup halaman bayarnya paling
     * lambat semenit sebelum booking kedaluwarsa dan stoknya dilepas. Paling sedikit satu menit.
     */
    private static function dueMinutes(Payment $payment): int
    {
        $seconds = $payment->expires_at === null ? 0 : (int) floor(now()->diffInSeconds($payment->expires_at, false));

        return max(1, intdiv(max(1, $seconds) - 1, 60));
    }

    /**
     * Nama barang tanpa simbol, karena sebagian kanal Doku menolak simbol.
     */
    private static function itemName(string $name, string $code): string
    {
        $plain = trim((string) preg_replace('/[^A-Za-z0-9]+/', ' ', Str::ascii($name)));

        return mb_substr($plain !== '' ? $plain : 'Booking '.str_replace('-', ' ', $code), 0, 255);
    }

    /**
     * Doku hanya menerima huruf pada nama pelanggan.
     */
    private static function customerName(string $name): string
    {
        return mb_substr(trim((string) preg_replace('/[^A-Za-z]+/', ' ', Str::ascii($name))), 0, 255);
    }
}
