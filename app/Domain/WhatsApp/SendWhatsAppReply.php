<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class SendWhatsAppReply implements ShouldQueue
{
    use Queueable;

    /** Batas pengulangan pengiriman ke Meta untuk galat yang pasti belum diterima (429 dan pra-koneksi). */
    public const int MAX_SEND_ATTEMPTS = 3;

    /** Cukup longgar untuk menunggu pesan sebelumnya pada percakapan yang sama selesai saat beberapa worker aktif. */
    public int $tries = 25;

    /** Galat tak terduga saat menyusun balasan tetap berhenti sesudah tiga kali percobaan. */
    public int $maxExceptions = 3;

    public int $timeout = 30;

    public function __construct(public readonly int $messageId) {}

    public function handle(ChatEngine $engine): void
    {
        $message = WhatsAppMessage::query()->find($this->messageId);
        if ($message === null) {
            return;
        }
        if ($message->state === 'sending') {
            // Worker sebelumnya bisa terhenti sesudah Meta menerima request.
            $this->finish('uncertain', 'worker_interrupted');

            return;
        }
        if ($message->state !== 'pending') {
            return;
        }

        $token = Config::string('whatsapp.access_token');
        $version = Config::string('whatsapp.graph_version');
        $phoneId = Config::string('whatsapp.phone_number_id');
        $recipient = $message->recipient;
        $reason = match (true) {
            ! Config::boolean('whatsapp.enabled') => 'disabled',
            $message->phone_number_id !== $phoneId, $message->hotel_id !== 1, ! WhatsAppMessage::hotelActive() => 'channel_inactive',
            $message->guest_timestamp <= now()->subDay()->getTimestamp() => 'window_closed',
            $recipient === null || $recipient === '' => 'recipient_pruned',
            $token === '', ! ctype_digit($phoneId), ! preg_match('/^v[0-9]+\.[0-9]+$/D', $version) => 'configuration',
            default => null,
        };
        if ($reason !== null) {
            WhatsAppMessage::query()->whereKey($message->id)->where('state', 'pending')
                ->update(['state' => 'skipped', 'failure_code' => $reason, 'inbound_text' => null]);

            return;
        }

        $claim = $this->claimAndPlan($message, $engine);
        if ($claim['status'] === 'wait') {
            $this->release(min(5, max(1, $this->attempts()) * 2));

            return;
        }
        if ($claim['status'] !== 'send') {
            return;
        }
        $body = $claim['body'];
        $attempt = $claim['attempt'];

        try {
            $addressField = ctype_digit($recipient) ? 'to' : 'recipient';
            $response = Http::withToken($token)->asJson()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(10)
                ->post("https://graph.facebook.com/{$version}/{$phoneId}/messages", [
                    'messaging_product' => 'whatsapp',
                    $addressField => $recipient,
                    'type' => 'text',
                    'context' => ['message_id' => $message->inbound_id],
                    'text' => ['body' => mb_strimwidth($body, 0, 4000, '…')],
                    'biz_opaque_callback_data' => 'dm-reply-'.$message->id,
                ]);
        } catch (ConnectionException $exception) {
            if (self::isPreConnectError($exception)) {
                $this->retryOrFail('connect_error', $attempt);
            } else {
                // Timeout sesudah request keluar atau sambungan putus di tengah jalan: jangan kirim ulang.
                $this->finish('uncertain', 'connection');
            }

            return;
        }

        if ($response->status() === 429) {
            $this->retryOrFail('http_429', $attempt);

            return;
        }
        if ($response->clientError()) {
            $this->finish('failed', 'http_'.$response->status());

            return;
        }
        $outboundId = $response->json('messages.0.id');
        if ($response->successful() && is_string($outboundId) && preg_match('/^[!-~]{1,255}$/D', $outboundId)) {
            $this->finish('accepted', outboundId: $outboundId);
        } else {
            // Galat 5xx atau respons tidak lengkap: status penerimaan di Meta tidak pasti.
            $this->finish('uncertain', 'http_'.$response->status());
        }
    }

    /**
     * Mengunci baris percakapan, memastikan tidak ada pesan lebih awal dari tamu yang sama yang masih diproses, menyusun
     * balasan satu kali, lalu menandai pesan ini "sending" dalam satu transaksi. Bila ada pesan lebih awal yang masih
     * "pending" atau "sending", job ditunda agar keadaan percakapan tidak tertukar dan balasan kedua tidak menyalip.
     *
     * @return array{status: 'send', body: string, attempt: int}|array{status: 'wait'|'skip'}
     */
    private function claimAndPlan(WhatsAppMessage $message, ChatEngine $engine): array
    {
        return DB::transaction(function () use ($message, $engine): array {
            $conversation = $message->conversation_id === null
                ? null : WhatsAppConversation::query()->lockForUpdate()->find($message->conversation_id);
            if ($conversation !== null) {
                $earlierInFlight = WhatsAppMessage::query()
                    ->where('conversation_id', $conversation->id)
                    ->where('id', '<', $message->id)
                    ->whereIn('state', ['pending', 'sending'])
                    ->exists();
                if ($earlierInFlight) {
                    return ['status' => 'wait'];
                }
            }

            $message->refresh();
            if ($message->state !== 'pending') {
                return ['status' => 'skip'];
            }

            $attempt = $message->send_attempts + 1;
            if ($message->reply_text !== null) {
                $claimed = WhatsAppMessage::query()->whereKey($message->id)->where('state', 'pending')
                    ->update(['state' => 'sending', 'send_attempts' => $attempt]);

                return $claimed === 1 ? ['status' => 'send', 'body' => $message->reply_text, 'attempt' => $attempt] : ['status' => 'skip'];
            }

            $state = $conversation?->state($message->guest_timestamp) ?? new ChatState;
            $turn = $message->message_type === 'text'
                ? $engine->reply($state, $message->inbound_text ?? '', $conversation?->business_phone)
                : $engine->unsupportedMedia($state, $conversation?->business_phone);

            $claimed = WhatsAppMessage::query()->whereKey($message->id)->where('state', 'pending')->update([
                'reply_text' => $turn->text, 'reply_action' => $turn->action, 'inbound_text' => null,
                'state' => 'sending', 'send_attempts' => $attempt,
            ]);
            if ($claimed !== 1) {
                return ['status' => 'skip'];
            }
            // Keadaan hanya maju bila balasannya tersimpan; pesan yang sudah gagal atau dilewati tidak mengubah isian.
            $conversation?->remember($turn->state, $message->guest_timestamp);
            if ($turn->trace !== null) {
                WhatsAppGeminiCall::record($message->id, $turn->trace);
            }

            return ['status' => 'send', 'body' => $turn->text, 'attempt' => $attempt];
        });
    }

    /**
     * Galat sebelum koneksi HTTP terbentuk (DNS gagal, koneksi ditolak, TLS handshake gagal, atau timeout saat
     * membuka koneksi). Pada galat ini request pasti belum mencapai Meta sehingga aman diulang.
     */
    private static function isPreConnectError(ConnectionException $exception): bool
    {
        $message = $exception->getMessage();
        if (preg_match('/\bcURL error (\d+):/i', $message, $match) !== 1) {
            return false;
        }
        $errno = (int) $match[1];
        if (in_array($errno, [5, 6, 7, 35, 51, 60], true)) {
            return true;
        }

        return $errno === 28 && preg_match('/\b(?:connection|resolving)\s+timed?\s+out\b/i', $message) === 1;
    }

    private function retryOrFail(string $code, int $attempt): void
    {
        if ($attempt < self::MAX_SEND_ATTEMPTS) {
            DB::transaction(function () use ($code, $attempt): void {
                if ($this->finish('pending', $code)) {
                    $this->release($attempt * 30);
                }
            });

            return;
        }
        $this->finish('failed', $code);
    }

    public function failed(): void
    {
        $this->finish('uncertain', 'worker_interrupted');
        WhatsAppMessage::query()->whereKey($this->messageId)->where('state', 'pending')
            ->update(['state' => 'failed', 'failure_code' => 'worker_failed', 'inbound_text' => null]);
    }

    private function finish(string $state, ?string $code = null, ?string $outboundId = null): bool
    {
        $update = ['state' => $state, 'failure_code' => $code];
        if ($outboundId !== null) {
            $update['outbound_id'] = $outboundId;
        }

        // Status delivered/read yang sudah masuk melalui webhook selalu dipertahankan.
        return WhatsAppMessage::query()->whereKey($this->messageId)->whereIn('state', ['sending', 'uncertain'])->update($update) === 1;
    }
}
