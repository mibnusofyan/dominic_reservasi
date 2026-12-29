<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\KeywordBaseline;
use Illuminate\Console\Command;

final class GeminiProbe extends Command
{
    protected $signature = 'chatbot:gemini {--question= : Pertanyaan sintetis; teks berdata pribadi tidak dikirim}';

    protected $description = 'Uji satu giliran sintetis melalui Gemini tanpa mengirim pesan WhatsApp.';

    public function handle(GeminiAssistant $assistant, KeywordBaseline $baseline): int
    {
        $question = $this->option('question');
        $question = is_string($question) && $question !== '' ? $question : GeminiAssistant::SMOKE;
        $reply = $assistant->reply($question);
        $result = ['baseline' => $baseline->predict($question)] + $reply;
        $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $this->output::OUTPUT_RAW);

        return $reply['status'] === 'ok' ? self::SUCCESS : self::FAILURE;
    }
}
