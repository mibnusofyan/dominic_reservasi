<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\WhatsApp\WhatsAppMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

final class WhatsAppStatus extends Command
{
    protected $signature = 'whatsapp:status';

    protected $description = 'Periksa kesiapan nomor uji Dominic dan hasil sepuluh pesan terakhir dengan ID tersamar.';

    public function handle(): int
    {
        $this->line('Kanal WhatsApp: '.(Config::boolean('whatsapp.enabled') ? 'aktif' : 'nonaktif'));
        foreach (['phone_number_id', 'verify_token', 'app_secret', 'access_token', 'graph_version'] as $key) {
            $this->line('WHATSAPP_'.strtoupper($key).': '.(Config::string('whatsapp.'.$key) !== '' ? 'terisi' : 'kosong'));
        }
        if (! Schema::hasTable('whatsapp_messages')) {
            $this->warn('Migrasi whatsapp_messages belum dijalankan.');

            return self::FAILURE;
        }
        $this->line('Dominic Hotel ID 1: '.(WhatsAppMessage::hotelActive() ? 'aktif' : 'tidak tersedia'));
        if (! Schema::hasTable('whatsapp_gemini_calls') || ! Schema::hasColumn('whatsapp_messages', 'reply_action')) {
            $this->warn('Migrasi percakapan Tahap 3 dan jejak Gemini belum dijalankan.');

            return self::FAILURE;
        }
        $rows = WhatsAppMessage::query()->with('geminiCall')->latest('id')->limit(10)
            ->get(['id', 'created_at', 'updated_at', 'inbound_id', 'outbound_id', 'state', 'failure_code', 'reply_action']);
        if ($rows->isEmpty()) {
            $this->line('Belum ada pesan uji tercatat.');

            return self::SUCCESS;
        }
        $this->table(['Masuk (WIB)', 'Diperbarui (WIB)', 'ID masuk (hash)', 'ID keluar (hash)', 'Status', 'Kode', 'Aksi', 'Gemini'], $rows->map(
            static fn (WhatsAppMessage $row): array => [
                $row->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                $row->updated_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                substr(hash('sha256', $row->inbound_id), 0, 12),
                $row->outbound_id === null ? '—' : substr(hash('sha256', $row->outbound_id), 0, 12),
                $row->state, $row->failure_code, $row->reply_action,
                $row->geminiCall === null ? '—' : $row->geminiCall->status.' '.($row->geminiCall->function ?? '').' · '.$row->geminiCall->total_tokens.' token · '.$row->geminiCall->elapsed_ms.' ms',
            ],
        )->all());

        return self::SUCCESS;
    }
}
