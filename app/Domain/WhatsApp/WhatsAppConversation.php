<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;

/**
 * Keadaan percakapan satu tamu dengan nomor bisnis Dominic. Tamu dikenali dari HMAC pengirimnya, sehingga tabel ini
 * tidak memuat nomor telepon atau identitas Meta. Isian dimulai lagi dari menu sesudah 24 jam tanpa pesan.
 *
 * @property int $id
 * @property int $hotel_id
 * @property string $phone_number_id
 * @property string $sender_hash
 * @property string|null $business_phone
 * @property string $stage
 * @property array<string, mixed>|null $slots
 * @property array<int, mixed>|null $history riwayat singkat untuk Gemini, terenkripsi
 * @property int|null $last_message_at waktu pesan tamu terakhir yang sudah dijawab, dalam detik Unix
 */
final class WhatsAppConversation extends Model
{
    public const int IDLE_SECONDS = 86400;

    protected $table = 'whatsapp_conversations';

    protected $guarded = ['id'];

    protected $hidden = ['history'];

    protected $attributes = ['stage' => 'menu'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['slots' => 'array', 'history' => 'encrypted:array', 'last_message_at' => 'integer'];
    }

    public static function senderHash(string $sender): string
    {
        return hash_hmac('sha256', $sender, 'whatsapp-sender|'.Config::string('app.key'));
    }

    /** Percakapan untuk pengirim ini; dibuat pada pesan pertama. */
    public static function track(string $phoneId, string $sender, ?string $businessPhone): self
    {
        $conversation = self::query()->firstOrCreate(
            ['phone_number_id' => $phoneId, 'sender_hash' => self::senderHash($sender)],
            ['hotel_id' => 1, 'business_phone' => $businessPhone],
        );
        if ($businessPhone !== null && $conversation->business_phone !== $businessPhone) {
            $conversation->update(['business_phone' => $businessPhone]);
        }

        return $conversation;
    }

    /** Keadaan untuk pesan pada waktu tersebut; kosong bila tamu tidak menulis selama 24 jam. */
    public function state(int $guestTimestamp): ChatState
    {
        if ($this->last_message_at !== null && $guestTimestamp - $this->last_message_at > self::IDLE_SECONDS) {
            return new ChatState;
        }

        return ChatState::restore($this->stage, $this->slots, $this->history);
    }

    /** Menyimpan keadaan sesudah satu giliran. Waktu pesan yang lebih lama tidak memundurkan waktu terakhir. */
    public function remember(ChatState $state, int $guestTimestamp): void
    {
        $this->update([
            'stage' => $state->stage,
            'slots' => $state->slots === [] ? null : $state->slots,
            'history' => $state->history === [] ? null : $state->history,
            'last_message_at' => max($this->last_message_at ?? 0, $guestTimestamp),
        ]);
    }
}
