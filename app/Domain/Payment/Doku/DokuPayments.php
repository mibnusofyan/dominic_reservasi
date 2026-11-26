<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\SettleBooking;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentLogType;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Payment\PaymentUnavailable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

/**
 * Pelunasan tagihan Doku dari notifikasi dan dari cek status (GET /orders/v1/status/{invoice}).
 *
 * Booking hanya lunas lewat SettleBooking::paid, yang mencocokkan nominal dari Doku dengan tagihan dan aman dijalankan
 * bersamaan, jadi notifikasi yang dikirim ulang dan cek status yang berjalan bersamaan tetap melunasi sekali.
 * Pembayaran yang datang setelah tagihan ditutup, atau dengan nominal berbeda, dicatat tanpa mengubah status.
 * Status selain SUCCESS tidak mengubah apa pun: di Doku Checkout, FAILED berarti satu percobaan bayar gagal dan tamu
 * masih bisa mencoba lagi, dan tagihan yang tidak dibayar kedaluwarsa lewat jadwal bookings:expire.
 */
final class DokuPayments
{
    public const string STATUS_PATH = '/orders/v1/status/';

    /** Cek status tidak dikirim segera setelah tagihan dibuat, sesuai anjuran Doku. */
    private const int CHECK_AFTER_SECONDS = 60;

    public function __construct(
        private readonly DokuAccounts $accounts,
        private readonly DokuClient $client,
        private readonly SettleBooking $settle,
    ) {}

    /**
     * Notifikasi yang tanda tangannya sudah diperiksa (DokuNotificationController). Notifikasi untuk tagihan yang tidak
     * dikenal tetap dicatat, supaya bisa ditelusuri.
     *
     * @param  array<mixed>  $notification
     */
    public function notified(array $notification): void
    {
        $invoice = data_get($notification, 'order.invoice_number');
        $payment = is_string($invoice) && $invoice !== ''
            ? Payment::query()->where('invoice_number', $invoice)->where('gateway', GatewayCode::Doku)->first()
            : null;

        DokuLog::write($payment, PaymentLogType::Notification, $notification, null, 200);

        if ($payment === null) {
            Log::warning('Notifikasi Doku untuk tagihan yang tidak dikenal.', ['invoice' => is_string($invoice) ? $invoice : null]);

            return;
        }

        $this->apply($payment, $notification);
    }

    /**
     * Status tagihan menurut Doku; booking dilunasi bila Doku mencatat pembayarannya berhasil.
     *
     * @return bool true bila booking menjadi lunas
     *
     * @throws PaymentUnavailable bila Doku tidak bisa dihubungi
     */
    public function check(Payment $payment): bool
    {
        $credentials = $this->accounts->forPayment($payment);

        if ($credentials === null) {
            Log::warning('Cek status Doku dilewati: akun Doku untuk tagihan ini tidak ada.', ['invoice' => $payment->invoice_number]);

            return false;
        }

        try {
            $response = $this->client->get($credentials, self::STATUS_PATH.rawurlencode((string) $payment->invoice_number));
        } catch (ConnectionException $exception) {
            DokuLog::write($payment, PaymentLogType::StatusCheck, null, null, null);

            throw new PaymentUnavailable('Doku tidak dapat dihubungi.', previous: $exception);
        }

        $json = $response->json();
        $status = is_array($json) ? $json : [];
        DokuLog::write($payment, PaymentLogType::StatusCheck, null, $status, $response->status());

        // Jawaban yang tidak berhasil atau untuk tagihan lain tidak pernah dipakai.
        if (! $response->successful() || data_get($status, 'order.invoice_number') !== $payment->invoice_number) {
            return false;
        }

        return $this->apply($payment, $status);
    }

    /**
     * Cek status tagihan yang masih menunggu dan belum lewat batas bayar, untuk pembayaran yang notifikasinya tidak
     * sampai (payments:reconcile).
     *
     * @return int jumlah booking yang menjadi lunas
     */
    public function reconcilePending(int $limit = 50): int
    {
        return $this->checkEach($this->pending()->where('expires_at', '>', now())->orderBy('id')->limit($limit)->get());
    }

    /**
     * Cek status sekali lagi untuk tagihan yang bookingnya lewat batas bayar, tepat sebelum booking itu kedaluwarsa
     * (bookings:expire), supaya pembayaran di menit terakhir yang notifikasinya terlambat tidak ikut kedaluwarsa. Batas
     * bayar terbaru lebih dulu.
     *
     * @return int jumlah booking yang menjadi lunas
     */
    public function reconcileOverdue(int $limit = 20): int
    {
        $overdue = $this->pending()
            ->whereHas('booking', static fn (Builder $query) => $query->where('status', BookingStatus::Pending)->where('expires_at', '<=', now()))
            ->orderByDesc('expires_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return $this->checkEach($overdue);
    }

    /**
     * @return Builder<Payment>
     */
    private function pending(): Builder
    {
        return Payment::query()
            ->where('gateway', GatewayCode::Doku)
            ->where('status', PaymentStatus::Pending)
            ->whereNotNull('invoice_number')
            ->where('created_at', '<=', now()->subSeconds(self::CHECK_AFTER_SECONDS));
    }

    /**
     * Berhenti pada gangguan pertama, supaya Doku yang tidak bisa dihubungi tidak menahan jadwal berikutnya.
     *
     * @param  iterable<Payment>  $payments
     */
    private function checkEach(iterable $payments): int
    {
        $paid = 0;

        foreach ($payments as $payment) {
            try {
                $paid += $this->check($payment) ? 1 : 0;
            } catch (PaymentUnavailable $exception) {
                Log::warning('Cek status Doku dihentikan.', ['invoice' => $payment->invoice_number, 'reason' => $exception->getMessage()]);

                break;
            }
        }

        return $paid;
    }

    /**
     * @param  array<mixed>  $data  notifikasi atau jawaban cek status
     * @return bool true bila booking menjadi lunas
     */
    private function apply(Payment $payment, array $data): bool
    {
        if (strtoupper(self::text(data_get($data, 'transaction.status')) ?? '') !== 'SUCCESS') {
            return false;
        }

        $amount = self::amount(data_get($data, 'order.amount'));
        $channel = self::text(data_get($data, 'channel.id'));
        $method = $channel === null ? null : mb_substr($channel, 0, 50);

        if ($amount === null) {
            Log::warning('Doku mencatat pembayaran tanpa nominal yang bisa dibaca.', ['invoice' => $payment->invoice_number]);

            return false;
        }

        if ($this->settle->paid($payment, $amount, $method)) {
            return true;
        }

        if ($this->settle->unsettled($payment, $amount, $method)) {
            Log::warning('Pembayaran Doku tidak melunasi booking: tagihan sudah ditutup atau nominalnya berbeda.', [
                'invoice' => $payment->invoice_number,
                'amount' => $amount,
            ]);
        }

        return false;
    }

    /**
     * Nominal rupiah tanpa desimal. Doku menulisnya sebagai angka atau teks, misalnya 150000 atau "150000.00".
     */
    private static function amount(mixed $value): ?int
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            return null;
        }

        $number = (float) $value;

        return $number >= 1 && $number === floor($number) ? (int) $number : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
