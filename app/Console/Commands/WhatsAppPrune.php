<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\WhatsApp\WhatsAppConversation;
use App\Domain\WhatsApp\WhatsAppGeminiCall;
use App\Domain\WhatsApp\WhatsAppMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

final class WhatsAppPrune extends Command
{
    /** Batas minimum penyimpanan kunci deduplikasi (hari), mengikuti periode kirim ulang webhook Meta. */
    public const int MIN_DEDUP_DAYS = 7;

    protected $signature = 'whatsapp:prune {--dry-run : Hitung baris yang akan dibersihkan tanpa mengubah database}';

    protected $description = 'Bersihkan isi percakapan, nomor tujuan, teks balasan, jejak Gemini, dan kunci deduplikasi WhatsApp yang melewati masa simpan.';

    public function handle(): int
    {
        if (! Schema::hasTable('whatsapp_messages') || ! Schema::hasTable('whatsapp_conversations') || ! Schema::hasTable('whatsapp_gemini_calls')) {
            $this->warn('Tabel WhatsApp belum lengkap; jalankan migrasi terlebih dahulu.');

            return self::FAILURE;
        }

        $contentDays = max(1, Config::integer('whatsapp.retention.content_days', 7));
        $dedupDays = max(self::MIN_DEDUP_DAYS, Config::integer('whatsapp.retention.dedup_days', 14));
        $traceDays = max(1, Config::integer('whatsapp.retention.trace_days', 14));

        $contentCutoff = now()->subDays($contentDays);
        $dedupCutoff = now()->subDays($dedupDays);
        $traceCutoff = now()->subDays($traceDays);
        $dryRun = (bool) $this->option('dry-run');

        $staleConversations = WhatsAppConversation::query()->where(static function ($query) use ($contentCutoff): void {
            $query->where(static fn ($q) => $q->whereNotNull('last_message_at')->where('last_message_at', '<', $contentCutoff->getTimestamp()))
                ->orWhere(static fn ($q) => $q->whereNull('last_message_at')->where('updated_at', '<', $contentCutoff));
        });

        // Pesan yang masih pending/sending tidak disentuh agar pengiriman berjalan tidak terganggu.
        $expiredMessages = WhatsAppMessage::query()
            ->where('created_at', '<', $dedupCutoff)
            ->whereNotIn('state', ['pending', 'sending']);

        $scrubMessages = WhatsAppMessage::query()
            ->where('created_at', '<', $contentCutoff)
            ->where('created_at', '>=', $dedupCutoff)
            ->whereNotIn('state', ['pending', 'sending'])
            ->where(static fn ($q) => $q->whereNotNull('recipient')->orWhereNotNull('inbound_text')->orWhereNotNull('reply_text'));

        $expiredTraces = WhatsAppGeminiCall::query()->where('created_at', '<', $traceCutoff);

        if ($dryRun) {
            $conversations = $staleConversations->count();
            $scrubbed = $scrubMessages->count();
            $traces = $expiredTraces->count();
            $deleted = $expiredMessages->count();
        } else {
            $conversations = $staleConversations->delete();
            $scrubbed = $scrubMessages->update(['recipient' => null, 'inbound_text' => null, 'reply_text' => null]);
            $traces = $expiredTraces->delete();
            $deleted = $expiredMessages->delete();
        }

        $prefix = $dryRun ? '[dry-run] ' : '';
        $this->line("{$prefix}Retensi WhatsApp (isi {$contentDays} hari, jejak {$traceDays} hari, deduplikasi {$dedupDays} hari):");
        $this->line("- Percakapan dihapus: {$conversations}");
        $this->line("- Pesan dikosongkan isinya (kunci deduplikasi dipertahankan): {$scrubbed}");
        $this->line("- Jejak Gemini dihapus: {$traces}");
        $this->line("- Baris pesan & kunci deduplikasi dihapus: {$deleted}");

        return self::SUCCESS;
    }
}
