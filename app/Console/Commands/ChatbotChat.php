<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\WhatsApp\ChatEngine;
use App\Domain\WhatsApp\ChatState;
use App\Domain\WhatsApp\IndonesianDate;
use App\Domain\WhatsApp\WhatsAppMessage;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Simulator chat di terminal untuk mesin percakapan yang sama dengan worker WhatsApp. Keadaan percakapan hanya ada di
 * memori: tidak ada baris percakapan atau pesan yang disimpan dan tidak ada request ke Meta. Gemini hanya dipanggil
 * bila mode demo aktif dan teksnya contoh sintetis yang sudah ditinjau, sama seperti di WhatsApp.
 */
final class ChatbotChat extends Command
{
    protected $signature = 'chatbot:chat
        {--message=* : Pesan yang dikirim berurutan lalu berhenti; tanpa opsi ini simulator berjalan interaktif}
        {--date= : Waktu WIB yang dianggap sekarang, misalnya 2026-12-12 atau "2026-12-12 09:00"}
        {--bot-phone= : Nomor WhatsApp bot, untuk memeriksa tautan admin yang mengarah kembali ke bot}';

    protected $description = 'Uji percakapan chatbot Dominic di terminal tanpa WhatsApp. Percakapan tidak disimpan dan tidak ada pesan terkirim.';

    public function handle(ChatEngine $engine): int
    {
        $previous = Carbon::getTestNow();
        try {
            $date = $this->option('date');
            if (is_string($date) && $date !== '') {
                try {
                    Carbon::setTestNow(CarbonImmutable::parse($date, 'Asia/Jakarta'));
                } catch (InvalidFormatException) {
                    $this->error('Format --date tidak dikenali. Contoh: 2026-12-12 atau "2026-12-12 09:00".');

                    return self::INVALID;
                }
            }
            if (! WhatsAppMessage::hotelActive()) {
                $this->error('Dominic Hotel (ID 1, kode DM) tidak aktif atau belum ada di database ini.');

                return self::FAILURE;
            }
            $phone = $this->option('bot-phone');
            $botPhone = is_string($phone) ? PhoneNumber::international($phone) : null;
            $now = now('Asia/Jakarta');
            $this->info('Simulator chatbot Dominic, '.IndonesianDate::long($now).' pukul '.$now->format('H.i').' WIB. Tidak ada pesan yang dikirim atau disimpan.');

            $state = new ChatState;
            $messages = (array) $this->option('message');
            if ($messages !== []) {
                foreach ($messages as $text) {
                    $this->line('Anda: '.$text);
                    $state = $this->exchange($engine, $state, (string) $text, $botPhone);
                }

                return self::SUCCESS;
            }

            $this->line('Ketik /reset untuk mengulang percakapan dan /keluar untuk berhenti.');
            while (true) {
                $text = $this->ask('Anda');
                $command = is_string($text) ? trim($text) : '/keluar';
                if (in_array($command, ['/keluar', '/exit', '/quit'], true)) {
                    return self::SUCCESS;
                }
                if ($command === '/reset') {
                    $state = new ChatState;
                    $this->line('Percakapan dimulai ulang.');

                    continue;
                }
                $state = $this->exchange($engine, $state, (string) $text, $botPhone);
            }
        } finally {
            Carbon::setTestNow($previous);
        }
    }

    private function exchange(ChatEngine $engine, ChatState $state, string $text, ?string $botPhone): ChatState
    {
        $turn = $engine->reply($state, $text, $botPhone);
        $this->line('Bot: '.$turn->text);
        if ($this->output->isVerbose()) {
            $this->line("[aksi {$turn->action}, tahap {$turn->state->stage}]");
            if ($turn->trace !== null) {
                $trace = $turn->trace;
                $this->line("[gemini {$trace['status']} ".($trace['function'] ?? '-')." · {$trace['model']} ".($trace['model_version'] ?? '')
                    ." · {$trace['prompt']} · {$trace['total_tokens']} token · {$trace['elapsed_ms']} ms]");
            }
        }
        $this->newLine();

        return $turn->state;
    }
}
