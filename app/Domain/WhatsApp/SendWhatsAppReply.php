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

    public int $tries = 3;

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
        $reason = match (true) {
            ! Config::boolean('whatsapp.enabled') => 'disabled',
            $message->phone_number_id !== $phoneId, $message->hotel_id !== 1, ! WhatsAppMessage::hotelActive() => 'channel_inactive',
            $message->guest_timestamp <= now()->subDay()->getTimestamp() => 'window_closed',
            $token === '', ! ctype_digit($phoneId), ! preg_match('/^v[0-9]+\.[0-9]+$/D', $version) => 'configuration',
            default => null,
        };
        $pending = WhatsAppMessage::query()->whereKey($message->id)->where('state', 'pending');
        if ($reason !== null) {
            $pending->update(['state' => 'skipped', 'failure_code' => $reason, 'inbound_text' => null]);

            return;
        }
        // Balasan disusun selagi pesan masih "pending": galat saat menyusun membuat job diulang tanpa menandai pengiriman
        // "uncertain", karena Meta belum dihubungi.
        $body = $this->plannedReply($message, $engine);
        if ($pending->update(['state' => 'sending']) !== 1) {
            return;
        }

        try {
            $recipient = $message->recipient;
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
        } catch (ConnectionException) {
            $this->finish('uncertain', 'connection');

            return;
        }

        if ($response->status() === 429 && $this->attempts() < $this->tries) {
            DB::transaction(function (): void {
                if ($this->finish('pending', 'http_429')) {
                    $this->release($this->attempts() * 30);
                }
            });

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
            $this->finish('uncertain', 'http_'.$response->status());
        }
    }

    /**
     * Balasan untuk pesan ini, disusun satu kali. Mesin percakapan berjalan dengan baris percakapan terkunci, sehingga
     * pesan dari tamu yang sama diproses bergantian. Balasan dan keadaan percakapan tersimpan dalam satu transaksi,
     * dan teks tamu dihapus pada saat yang sama. Pengulangan job, misalnya sesudah HTTP 429, memakai balasan yang
     * tersimpan tanpa menjalankan mesin atau Gemini lagi.
     */
    private function plannedReply(WhatsAppMessage $message, ChatEngine $engine): string
    {
        if ($message->reply_text !== null) {
            return $message->reply_text;
        }

        return DB::transaction(function () use ($message, $engine): string {
            $conversation = $message->conversation_id === null
                ? null : WhatsAppConversation::query()->lockForUpdate()->find($message->conversation_id);
            $message->refresh();
            if ($message->reply_text !== null) {
                return $message->reply_text;
            }
            $turn = $engine->reply(
                $conversation?->state($message->guest_timestamp) ?? new ChatState,
                $message->inbound_text ?? '',
                $conversation?->business_phone,
            );
            $planned = WhatsAppMessage::query()->whereKey($message->id)->where('state', 'pending')
                ->update(['reply_text' => $turn->text, 'reply_action' => $turn->action, 'inbound_text' => null]);
            // Keadaan hanya maju bila balasannya tersimpan; pesan yang sudah gagal atau dilewati tidak mengubah isian.
            if ($planned === 1) {
                $conversation?->remember($turn->state, $message->guest_timestamp);
                if ($turn->trace !== null) {
                    WhatsAppGeminiCall::record($message->id, $turn->trace);
                }
            }

            return $turn->text;
        });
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
