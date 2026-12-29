<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Satu pesan masuk tamu (teks atau media yang belum didukung) dan satu balasan yang direncanakan untuknya.
 *
 * Teks tamu hanya disimpan terenkripsi di `inbound_text` sampai balasan selesai disusun, lalu dihapus. Nomor tujuan dan
 * teks balasan dikosongkan lewat `whatsapp:prune` sesudah masa simpan isi, sedangkan kunci deduplikasi (`inbound_id`)
 * dipertahankan minimal 7 hari. Antrean hanya membawa ID baris ini.
 *
 * @property int $id
 * @property int $hotel_id
 * @property int|null $conversation_id
 * @property string $phone_number_id
 * @property string $inbound_id
 * @property string|null $outbound_id
 * @property string|null $recipient
 * @property int $guest_timestamp
 * @property string $message_type
 * @property string|null $inbound_text
 * @property string $state
 * @property int $send_attempts
 * @property string|null $failure_code
 * @property string|null $reply_text Balasan yang disusun sebelum dikirim, dipakai ulang bila job diulang.
 * @property string|null $reply_action Tindakan mesin percakapan, misalnya admin bila tautan admin ditawarkan.
 */
final class WhatsAppMessage extends Model
{
    /** Panjang teks tamu yang disimpan untuk mesin percakapan. */
    public const int MAX_TEXT = 1000;

    protected $table = 'whatsapp_messages';

    protected $guarded = ['id'];

    protected $hidden = ['recipient', 'inbound_text'];

    protected $attributes = ['state' => 'pending', 'message_type' => 'text', 'send_attempts' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['recipient' => 'encrypted', 'inbound_text' => 'encrypted', 'guest_timestamp' => 'integer', 'send_attempts' => 'integer'];
    }

    /** @return HasOne<WhatsAppGeminiCall, $this> */
    public function geminiCall(): HasOne
    {
        return $this->hasOne(WhatsAppGeminiCall::class, 'message_id');
    }

    public static function hotelActive(): bool
    {
        return DominicInventory::activeHotel()->exists();
    }

    /** Mencatat pesan baru dan job balasannya dalam satu transaksi; ID pesan yang sama tidak diantrekan dua kali. */
    public static function enqueue(
        string $phoneId,
        string $messageId,
        string $sender,
        int $timestamp,
        ?string $text,
        ?string $businessPhone = null,
        string $type = 'text',
    ): void {
        DB::transaction(static function () use ($phoneId, $messageId, $sender, $timestamp, $text, $businessPhone, $type): void {
            $conversation = WhatsAppConversation::track($phoneId, $sender, $businessPhone);
            $message = self::query()->firstOrCreate(
                ['phone_number_id' => $phoneId, 'inbound_id' => $messageId],
                [
                    'hotel_id' => 1, 'conversation_id' => $conversation->id, 'recipient' => $sender, 'guest_timestamp' => $timestamp,
                    'message_type' => $type,
                    'inbound_text' => $type === 'text' && $text !== null ? mb_substr($text, 0, self::MAX_TEXT) : null,
                ],
            );

            if ($message->wasRecentlyCreated) {
                Queue::connection('whatsapp')->pushOn('whatsapp', new SendWhatsAppReply($message->id));
            }
        }, 3);
    }

    /** @param array<string, mixed> $status */
    public static function recordStatus(string $phoneId, array $status): void
    {
        $id = $status['id'] ?? null;
        $state = $status['status'] ?? null;
        $previous = match ($state) {
            'sent' => ['sending', 'uncertain', 'accepted'],
            'failed' => ['sending', 'uncertain', 'accepted', 'sent'],
            'delivered' => ['sending', 'uncertain', 'accepted', 'sent', 'failed'],
            'read' => ['sending', 'uncertain', 'accepted', 'sent', 'failed', 'delivered'],
            default => [],
        };
        if (! is_string($id) || ! preg_match('/^[!-~]{1,255}$/D', $id) || $previous === []) {
            return;
        }

        $query = self::query()->where('hotel_id', 1)->where('phone_number_id', $phoneId)->whereIn('state', $previous);
        $reference = $status['biz_opaque_callback_data'] ?? null;
        if (is_string($reference) && preg_match('/^dm-reply-([1-9][0-9]{0,17})$/D', $reference, $matches)) {
            // Status bisa tiba sebelum respons HTTP atau sesudah worker mengalami timeout.
            $query->whereKey((int) $matches[1])->where(static fn ($q) => $q->whereNull('outbound_id')->orWhere('outbound_id', $id));
        } else {
            $query->where('outbound_id', $id);
        }

        $code = data_get($status, 'errors.0.code');
        $query->update([
            'outbound_id' => $id, 'state' => $state,
            'failure_code' => $state === 'failed' ? (is_numeric($code) ? substr((string) $code, 0, 40) : 'delivery_failed') : null,
        ]);
    }
}
