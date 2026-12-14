<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\GeminiTools;
use Illuminate\Console\Command;

final class GeminiProbe extends Command
{
    protected $signature = 'chatbot:gemini {--question= : Pertanyaan sintetis yang telah ditinjau}';

    protected $description = 'Uji satu giliran sintetis melalui Gemini tanpa mengirim pesan WhatsApp.';

    public function handle(GeminiAssistant $assistant, GeminiTools $tools): int
    {
        $question = $this->option('question') ?? GeminiAssistant::SMOKE;
        $start = hrtime(true);
        $reply = $assistant->reply($question);
        $result = [
            'model' => GeminiAssistant::MODEL, 'prompt' => GeminiAssistant::PROMPT, 'tools' => GeminiTools::VERSION,
            'elapsed_ms' => (int) ((hrtime(true) - $start) / 1e6),
            'baseline' => $this->baseline($question, $tools),
        ] + $reply;
        $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $this->output::OUTPUT_RAW);

        return $reply['status'] === 'ok' ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Pembanding sederhana: prioritas reservasi, kemudian kecocokan kata pada judul FAQ.
     *
     * @return array{action: string, args: array<string, int>}
     */
    private function baseline(string $question, GeminiTools $tools): array
    {
        $question = mb_strtolower($question);
        if (preg_match('/\b(admin|reservasi|pesan kamar|booking)\b/u', $question)) {
            return ['action' => 'admin', 'args' => []];
        }
        if (preg_match('/\b(tersedia|stok|ketersediaan|harga kamar)\b/u', $question)) {
            return ['action' => 'availability', 'args' => []];
        }
        // preg_split mengembalikan false bila teks bukan UTF-8 yang sah; teks seperti itu tidak cocok dengan topik mana pun.
        $words = preg_split('/[^\pL\pN-]+/u', $question, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $best = 0;
        $match = ['action' => 'clarify', 'args' => []];
        foreach ($tools->topics() as $id => $topic) {
            $keywords = preg_split('/[^\pL\pN-]+/u', mb_strtolower($topic['question']), flags: PREG_SPLIT_NO_EMPTY) ?: [];
            $score = count(array_intersect(array_unique($words), array_diff($keywords, ['dan', 'di', 'ke', 'atau', 'yang', 'untuk'])));
            if ($score > $best) {
                $best = $score;
                $match = ['action' => 'faq', 'args' => ['topic' => $id]];
            }
        }

        return $match;
    }
}
