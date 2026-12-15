<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Satu panggilan Gemini untuk pesan tamu yang tidak dipahami mesin percakapan secara lokal.
 *
 * Teks tamu lebih dulu melewati penyaring data pribadi; teks yang tertahan tidak pernah dikirim. Gemini menerima
 * keadaan percakapan dan beberapa giliran terakhir sebagai konteks, lalu wajib memilih satu fungsi baca. Laravel
 * memvalidasi fungsi dan argumennya sebelum dijalankan. Setiap hasil membawa jejak model, fungsi, token dan waktu.
 *
 * @phpstan-import-type Turn from ChatState
 *
 * @phpstan-type Trace array{model: string, model_version: string|null, prompt: string, tools: string, status: string, function: string|null, args: array<string, mixed>, requests: int, prompt_tokens: int, output_tokens: int, total_tokens: int, elapsed_ms: int}
 * @phpstan-type Reply array{status: string, action: string, args: array<string, mixed>, text: string, requests: int, tokens: int, trace: Trace}
 */
final class GeminiAssistant
{
    public const string MODEL = 'gemini-3.5-flash-lite';

    public const string PROMPT = 'dm-context-v2';

    public const string SMOKE = 'Kalau saya terlambat check-out sampai jam lima sore, bagaimana biayanya?';

    public const string FALLBACK = 'Silakan hubungi resepsionis Dominic Hotel untuk bantuan lebih lanjut.';

    /** Pesan yang lebih panjang tidak dikirim ke Gemini. */
    public const int MAX_INPUT = 600;

    private const array SLOT_LABELS = ['check_in' => 'check-in', 'check_out' => 'check-out', 'nights' => 'malam', 'rooms' => 'kamar', 'guests' => 'tamu', 'choice_name' => 'pilihan kamar'];

    public function __construct(private GeminiTools $tools, private PrivacyFilter $privacy) {}

    /** @return Reply */
    public function reply(string $input, ChatState $state = new ChatState): array
    {
        $input = trim($input);
        $status = match (true) {
            $input === '' => 'empty',
            mb_strlen($input) > self::MAX_INPUT => 'too_long',
            $this->privacy->check($input) !== null => 'private_data',
            ! WhatsAppMessage::hotelActive() => 'hotel_inactive',
            Config::string('whatsapp.gemini_key') === '' => 'missing_key',
            default => null,
        };
        if ($status !== null) {
            return self::result($status);
        }

        $start = hrtime(true);
        $elapsed = static fn (): int => (int) ((hrtime(true) - $start) / 1e6);
        try {
            $response = Http::withHeaders(['x-goog-api-key' => Config::string('whatsapp.gemini_key')])->withoutRedirecting()
                ->connectTimeout(3)->timeout(8)->post('https://generativelanguage.googleapis.com/v1beta/models/'.self::MODEL.':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $this->prompt($state)]]],
                    'contents' => $this->contents($state, $input),
                    'tools' => [['functionDeclarations' => $this->tools->declarations()]],
                    'toolConfig' => ['functionCallingConfig' => ['mode' => 'ANY']],
                    'generationConfig' => ['maxOutputTokens' => 1024],
                ]);
        } catch (ConnectionException) {
            return self::result('connection', requests: 1, elapsed: $elapsed());
        }
        $usage = [
            'model_version' => is_string($response->json('modelVersion')) ? $response->json('modelVersion') : null,
            'prompt_tokens' => (int) $response->json('usageMetadata.promptTokenCount', 0),
            'output_tokens' => (int) $response->json('usageMetadata.candidatesTokenCount', 0),
            'total_tokens' => (int) $response->json('usageMetadata.totalTokenCount', 0),
        ];
        if (! $response->successful()) {
            return self::result('http_'.$response->status(), requests: 1, elapsed: $elapsed(), usage: $usage);
        }
        $parts = $response->json('candidates.0.content.parts');
        $calls = is_array($parts) ? array_values(array_filter(array_column($parts, 'functionCall'), 'is_array')) : [];
        $call = $calls[0] ?? [];
        $name = $call['name'] ?? null;
        $args = $call['args'] ?? [];
        if ($response->json('candidates.0.finishReason') !== 'STOP' || count($calls) !== 1 || ! is_string($name) || ! is_array($args)) {
            return self::result('invalid_call', requests: 1, elapsed: $elapsed(), usage: $usage);
        }
        try {
            $text = $this->tools->execute($name, $args);
        } catch (InvalidArgumentException) {
            return self::result('invalid_call', requests: 1, elapsed: $elapsed(), usage: $usage);
        }

        /** @var array<string, mixed> $args */
        return self::result('ok', $name, $args, $text, 1, $elapsed(), $usage);
    }

    /** Instruksi sistem: aturan jawaban, tanggal hari ini, keadaan percakapan dan daftar topik FAQ. */
    private function prompt(ChatState $state): string
    {
        $known = [];
        foreach (self::SLOT_LABELS as $key => $label) {
            $value = $state->slots[$key] ?? null;
            if (is_string($value) || is_int($value)) {
                $known[] = "{$label} {$value}";
            }
        }
        $topics = [];
        foreach ($this->tools->topics() as $id => $topic) {
            $topics[] = $id.' '.$topic['question'];
        }
        $today = now('Asia/Jakarta');

        return implode("\n", [
            'Anda asisten informasi WhatsApp Dominic Hotel Purwokerto. Pilih tepat satu fungsi untuk pesan terakhir tamu; riwayat hanya konteks.',
            'Reservasi, pembayaran dan harga akhir diproses admin hotel: pilih admin untuk niat memesan, meminta manusia, atau hal di luar cakupan.',
            'Jangan menebak tanggal, jumlah kamar, jumlah tamu, tarif atau stok. Bila ada yang kurang, pilih clarify untuk isian itu.',
            'Tulis tanggal sebagai YYYY-MM-DD. Hari ini '.IndonesianDate::long($today).' ('.$today->toDateString().') WIB.',
            'Tahap percakapan: '.$state->stage.'. Isian yang sudah diketahui: '.($known === [] ? 'belum ada' : implode(', ', $known)).'.'
                .(($ask = $state->text('ask')) !== null ? " Bot terakhir menanyakan {$ask}." : ''),
            'Daftar topik FAQ:',
            ...$topics,
        ]);
    }

    /**
     * Riwayat singkat lalu pesan terakhir tamu, dalam format percakapan Gemini.
     *
     * @return list<array{role: string, parts: list<array{text: string}>}>
     */
    private function contents(ChatState $state, string $input): array
    {
        $contents = [];
        foreach ($state->history as $turn) {
            $contents[] = ['role' => $turn['role'] === 'tamu' ? 'user' : 'model', 'parts' => [['text' => $turn['text']]]];
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => $input]]];

        return $contents;
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array{model_version: string|null, prompt_tokens: int, output_tokens: int, total_tokens: int}  $usage
     * @return Reply
     */
    private static function result(string $status, ?string $function = null, array $args = [], string $text = self::FALLBACK, int $requests = 0, int $elapsed = 0, array $usage = ['model_version' => null, 'prompt_tokens' => 0, 'output_tokens' => 0, 'total_tokens' => 0]): array
    {
        return [
            'status' => $status, 'action' => $function ?? 'fallback', 'args' => $args, 'text' => $text,
            'requests' => $requests, 'tokens' => $usage['total_tokens'],
            'trace' => ['model' => self::MODEL, 'prompt' => self::PROMPT, 'tools' => GeminiTools::VERSION, 'status' => $status,
                'function' => $function, 'args' => $args, 'requests' => $requests, 'elapsed_ms' => $elapsed] + $usage,
        ];
    }
}
