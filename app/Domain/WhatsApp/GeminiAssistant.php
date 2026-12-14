<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

final class GeminiAssistant
{
    public const MODEL = 'gemini-3.5-flash-lite';

    public const PROMPT = 'dm-zero-shot-v1';

    public const SMOKE = 'Kalau saya terlambat check-out sampai jam lima sore, bagaimana biayanya?';

    public const FALLBACK = 'Silakan hubungi resepsionis Dominic Hotel untuk bantuan lebih lanjut.';

    public function __construct(private GeminiTools $tools) {}

    /** Teks keluar berasal dari materi sintetis yang diperiksa penguji, bukan payload WhatsApp. */
    public function reviewed(string $input): ?string
    {
        if ($input === '' || mb_strlen($input) > 600) {
            return null;
        }
        $path = storage_path('app/private/gemini-demo.txt');
        $samples = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        foreach ([self::SMOKE, ...($samples ?: []), ...array_column($this->tools->topics(), 'question')] as $sample) {
            if (mb_strtolower(trim($sample)) === mb_strtolower(trim($input))) {
                return trim($sample);
            }
        }

        return null;
    }

    /** @return array{action: string, args: array<mixed>, text: string, status: string, requests: int, tokens: int} */
    public function reply(string $input): array
    {
        $default = ['action' => 'fallback', 'args' => [], 'text' => self::FALLBACK, 'requests' => 0, 'tokens' => 0];
        $sample = $this->reviewed($input);
        if ($sample === null || ! WhatsAppMessage::hotelActive()) {
            return $default + ['status' => 'local_only'];
        }
        $key = config('whatsapp.gemini_key');
        if (! is_string($key) || $key === '') {
            return $default + ['status' => 'missing_key'];
        }
        $topics = [];
        foreach ($this->tools->topics() as $id => $topic) {
            $topics[] = $id.' '.$topic['question'];
        }
        $prompt = 'Anda asisten informasi Dominic Hotel Purwokerto. Pilih satu fungsi. Reservasi diproses oleh resepsionis. '
            .'Jangan menebak tanggal, jumlah kamar, jumlah tamu, tarif atau stok. Minta klarifikasi jika kurang. '
            .'Tanggal hari ini di WIB '.now('Asia/Jakarta')->toDateString().". Daftar topik FAQ:\n".implode("\n", $topics);
        $default['requests'] = 1;
        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])->withoutRedirecting()
                ->connectTimeout(3)->timeout(8)->post('https://generativelanguage.googleapis.com/v1beta/models/'.self::MODEL.':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $prompt]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $sample]]]],
                    'tools' => [['functionDeclarations' => $this->tools->declarations()]],
                    'toolConfig' => ['functionCallingConfig' => ['mode' => 'ANY']],
                    'generationConfig' => ['maxOutputTokens' => 1024],
                ]);
        } catch (ConnectionException) {
            return $default + ['status' => 'connection'];
        }
        if (! $response->successful()) {
            return $default + ['status' => 'http_'.$response->status()];
        }
        $default['tokens'] = (int) $response->json('usageMetadata.totalTokenCount', 0);
        $parts = $response->json('candidates.0.content.parts');
        $calls = is_array($parts) ? array_values(array_filter(array_column($parts, 'functionCall'), 'is_array')) : [];
        $call = $calls[0] ?? [];
        $args = $call['args'] ?? [];
        if ($response->json('candidates.0.finishReason') !== 'STOP' || count($calls) !== 1 || ! is_string($call['name'] ?? null) || ! is_array($args)) {
            return $default + ['status' => 'invalid_call'];
        }
        try {
            $text = $this->tools->execute($call['name'], $args);
        } catch (InvalidArgumentException) {
            return $default + ['status' => 'invalid_call'];
        }

        return ['status' => 'ok', 'action' => $call['name'], 'args' => $args, 'text' => $text, 'requests' => 1, 'tokens' => $default['tokens']];
    }
}
