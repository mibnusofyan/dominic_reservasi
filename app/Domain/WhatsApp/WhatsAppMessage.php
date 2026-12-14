<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Satu pesan teks tamu dan satu balasan yang direncanakan untuk Tahap 1.
 *
 * @property int $id
 * @property int $hotel_id
 * @property string $phone_number_id
 * @property string $inbound_id
 * @property string|null $outbound_id
 * @property string $recipient
 * @property int $guest_timestamp
 * @property string $state
 * @property string|null $failure_code
 * @property string|null $demo_reply Jawaban mode demo Gemini, disimpan sebelum dikirim.
 */
final class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $guarded = ['id'];

    protected $hidden = ['recipient'];

    protected $attributes = ['state' => 'pending'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['recipient' => 'encrypted', 'guest_timestamp' => 'integer'];
    }

    public static function hotelActive(): bool
    {
        return DominicInventory::activeHotel()->exists();
    }

    public static function enqueue(string $phoneId, string $messageId, string $sender, int $timestamp, ?string $sample = null): void
    {
        DB::transaction(static function () use ($phoneId, $messageId, $sender, $timestamp, $sample): void {
            $message = self::query()->firstOrCreate(
                ['phone_number_id' => $phoneId, 'inbound_id' => $messageId],
                ['hotel_id' => 1, 'recipient' => $sender, 'guest_timestamp' => $timestamp],
            );

            if ($message->wasRecentlyCreated) {
                Queue::connection('whatsapp')->pushOn('whatsapp', new SendWhatsAppReply($message->id, $sample));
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
