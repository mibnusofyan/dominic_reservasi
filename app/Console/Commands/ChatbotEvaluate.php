<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\WhatsApp\ChatState;
use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\GeminiTools;
use App\Domain\WhatsApp\KeywordBaseline;
use App\Domain\WhatsApp\PrivacyFilter;
use App\Domain\WhatsApp\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;

/**
 * Membandingkan Gemini dengan baseline kata kunci pada set kasus yang sama (RENCANA §2.2).
 *
 * Kasus dibaca dari berkas JSONL di luar repo, satu kasus per baris:
 * {"id": "F01", "kelompok": "faq", "tahap": "menu", "isian": {}, "konteks": [{"role": "tamu", "text": "…"}],
 *  "teks": "…", "harapan": {"fungsi": "faq", "argumen": {"topic": 2}}}
 * Fungsi yang diharapkan: faq, catalog, availability, admin, clarify, atau private bila teks harus ditahan penyaring.
 * Laporan JSON hanya memuat ID kasus, harapan, prediksi dan pemakaian; teks kasus tidak ikut tersimpan.
 *
 * @phpstan-type Prediction array{fungsi: string, argumen: array<string, mixed>, status: string, token: int, ms: int, requests: int, tepat_fungsi: bool, tepat_argumen: bool}
 * @phpstan-type TestCase array{id: string, kelompok: string|null, state: ChatState, teks: string, fungsi: string, argumen: array<string, mixed>}
 */
final class ChatbotEvaluate extends Command
{
    protected $signature = 'chatbot:evaluate
        {--cases= : Berkas JSONL berisi kasus uji, sebaiknya di luar repo}
        {--date= : Waktu WIB acuan untuk tanggal relatif, misalnya "2026-12-12 09:00"}
        {--sleep=4000 : Jeda dalam milidetik antar panggilan Gemini, untuk batas free tier}
        {--baseline-only : Hanya jalankan baseline kata kunci, tanpa Gemini}
        {--output= : Path laporan JSON; bawaan di storage/app/private/chatbot-evaluasi}';

    protected $description = 'Bandingkan Gemini dengan baseline kata kunci pada set kasus uji dan catat ketepatan, waktu serta token.';

    private const array FUNCTIONS = ['faq', 'catalog', 'availability', 'admin', 'clarify', 'private'];

    public function handle(GeminiAssistant $assistant, KeywordBaseline $baseline, PrivacyFilter $privacy): int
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
            $path = $this->option('cases');
            if (! is_string($path) || ! is_file($path)) {
                $this->error('Berkas kasus tidak ditemukan. Berikan path JSONL dengan --cases.');

                return self::INVALID;
            }
            try {
                $cases = $this->cases($path);
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::INVALID;
            }
            $withGemini = ! $this->option('baseline-only');
            if ($withGemini && (Config::string('whatsapp.gemini_key') === '' || ! WhatsAppMessage::hotelActive())) {
                $this->error('GEMINI_API_KEY kosong atau Dominic Hotel tidak aktif. Isi kuncinya, atau jalankan dengan --baseline-only.');

                return self::FAILURE;
            }

            $sleep = max(0, (int) $this->option('sleep'));
            $results = [];
            foreach ($cases as $index => $case) {
                $row = ['id' => $case['id'], 'kelompok' => $case['kelompok'], 'harapan' => ['fungsi' => $case['fungsi'], 'argumen' => $case['argumen']]];
                $row['baseline'] = $this->baseline($case, $baseline, $privacy);
                if ($withGemini) {
                    if ($index > 0 && $sleep > 0) {
                        usleep($sleep * 1000);
                    }
                    $row['gemini'] = $this->gemini($case, $assistant);
                }
                $results[] = $row;
            }

            $summary = ['baseline' => self::summary(array_column($results, 'baseline'), $cases)];
            if ($withGemini) {
                $summary = ['gemini' => self::summary(array_column($results, 'gemini'), $cases)] + $summary;
            }
            $report = [
                'dibuat' => now('Asia/Jakarta')->toIso8601String(),
                'berkas_kasus' => basename($path), 'sha256_kasus' => (string) hash_file('sha256', $path), 'jumlah_kasus' => count($cases),
                'model' => GeminiAssistant::MODEL, 'prompt' => GeminiAssistant::PROMPT, 'tools' => GeminiTools::VERSION,
                'ringkasan' => $summary, 'kasus' => $results,
            ];
            $output = $this->option('output');
            $output = is_string($output) && $output !== ''
                ? $output : storage_path('app/private/chatbot-evaluasi/evaluasi-'.now('Asia/Jakarta')->format('Ymd-His').'.json');
            File::ensureDirectoryExists(dirname($output));
            File::put($output, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $this->line(count($cases).' kasus dari '.basename($path).' · '.GeminiAssistant::MODEL.' · '.GeminiAssistant::PROMPT.' · '.GeminiTools::VERSION);
            $this->table(['Ukuran', ...array_map(ucfirst(...), array_keys($summary))], self::rows($summary));
            $this->line('Laporan: '.$output);

            return self::SUCCESS;
        } finally {
            Carbon::setTestNow($previous);
        }
    }

    /**
     * @param  TestCase  $case
     * @return Prediction
     */
    private function gemini(array $case, GeminiAssistant $assistant): array
    {
        $reply = $assistant->reply($case['teks'], $case['state']);
        $function = match ($reply['status']) {
            'ok' => $reply['action'],
            'private_data' => 'private',
            default => 'galat_'.$reply['status'],
        };

        return self::judge($case, $function, $reply['args'], $reply['status'], $reply['tokens'], $reply['trace']['elapsed_ms'], $reply['requests']);
    }

    /**
     * @param  TestCase  $case
     * @return Prediction
     */
    private function baseline(array $case, KeywordBaseline $baseline, PrivacyFilter $privacy): array
    {
        $start = hrtime(true);
        $prediction = $privacy->check($case['teks']) !== null ? ['action' => 'private', 'args' => []] : $baseline->predict($case['teks']);

        return self::judge($case, $prediction['action'], $prediction['args'], 'ok', 0, (int) ((hrtime(true) - $start) / 1e6), 0);
    }

    /**
     * Fungsi tepat bila namanya sama; argumen tepat bila fungsinya tepat dan setiap argumen yang diharapkan sama persis.
     *
     * @param  TestCase  $case
     * @param  array<string, mixed>  $args
     * @return Prediction
     */
    private static function judge(array $case, string $function, array $args, string $status, int $tokens, int $ms, int $requests): array
    {
        $functionOk = $function === $case['fungsi'];
        $argsOk = $functionOk;
        foreach ($case['argumen'] as $key => $value) {
            $argsOk = $argsOk && array_key_exists($key, $args) && $args[$key] === $value;
        }

        return ['fungsi' => $function, 'argumen' => $args, 'status' => $status, 'token' => $tokens, 'ms' => $ms, 'requests' => $requests,
            'tepat_fungsi' => $functionOk, 'tepat_argumen' => $argsOk];
    }

    /**
     * @param  list<Prediction>  $predictions
     * @param  list<TestCase>  $cases
     * @return array<string, int|float|string>
     */
    private static function summary(array $predictions, array $cases): array
    {
        $count = count($predictions);
        $admin = array_keys(array_filter($cases, static fn (array $case): bool => $case['fungsi'] === 'admin'));
        $adminHits = count(array_filter($admin, static fn (int $index): bool => $predictions[$index]['fungsi'] === 'admin'));
        $times = array_column($predictions, 'ms');
        sort($times);

        return [
            'fungsi_tepat' => self::percent(count(array_filter(array_column($predictions, 'tepat_fungsi'))), $count),
            'fungsi_dan_argumen_tepat' => self::percent(count(array_filter(array_column($predictions, 'tepat_argumen'))), $count),
            'recall_admin' => $admin === [] ? '—' : self::percent($adminHits, count($admin)),
            'galat_layanan' => count(array_filter($predictions, static fn (array $p): bool => str_starts_with($p['fungsi'], 'galat_'))),
            'request' => array_sum(array_column($predictions, 'requests')),
            'token_total' => array_sum(array_column($predictions, 'token')),
            'token_per_kasus' => $count === 0 ? 0 : round(array_sum(array_column($predictions, 'token')) / $count, 1),
            'waktu_rata_ms' => $count === 0 ? 0 : (int) round(array_sum($times) / $count),
            'waktu_p95_ms' => $times === [] ? 0 : $times[(int) ceil(0.95 * count($times)) - 1],
        ];
    }

    /**
     * @param  array<string, array<string, int|float|string>>  $summary
     * @return list<list<int|float|string>>
     */
    private static function rows(array $summary): array
    {
        $rows = [];
        foreach (array_keys(reset($summary) ?: []) as $metric) {
            $rows[] = [str_replace('_', ' ', $metric), ...array_map(static fn (array $values): int|float|string => $values[$metric], array_values($summary))];
        }

        return $rows;
    }

    private static function percent(int $part, int $whole): string
    {
        return $whole === 0 ? '—' : round(100 * $part / $whole, 1).'% ('.$part.'/'.$whole.')';
    }

    /**
     * Membaca dan memeriksa kasus; galat menyebut nomor baris tanpa mengutip isi kasus.
     *
     * @return list<TestCase>
     */
    private function cases(string $path): array
    {
        $cases = [];
        $ids = [];
        foreach (File::lines($path) as $number => $line) {
            if (trim($line) === '') {
                continue;
            }
            $where = 'Baris '.($number + 1).': ';
            try {
                $data = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException($where.'bukan JSON yang sah.');
            }
            $id = is_array($data) ? ($data['id'] ?? null) : null;
            $text = is_array($data) ? ($data['teks'] ?? null) : null;
            $expected = is_array($data) ? ($data['harapan'] ?? null) : null;
            if (! is_array($data) || ! is_string($id) || $id === '' || ! is_string($text) || ! is_array($expected)
                || ! in_array($expected['fungsi'] ?? null, self::FUNCTIONS, true) || ! is_array($expected['argumen'] ?? [])) {
                throw new RuntimeException($where.'perlu id, teks, dan harapan.fungsi ('.implode(', ', self::FUNCTIONS).').');
            }
            if (isset($ids[$id])) {
                throw new RuntimeException($where."ID {$id} sudah dipakai.");
            }
            $ids[$id] = true;
            $stage = $data['tahap'] ?? null;
            $slots = $data['isian'] ?? [];
            $state = ChatState::restore(is_string($stage) ? $stage : null, is_array($slots) ? $slots : []);
            $turns = $data['konteks'] ?? [];
            foreach (is_array($turns) ? $turns : [] as $turn) {
                if (! is_array($turn) || ! in_array($turn['role'] ?? null, ['tamu', 'bot'], true) || ! is_string($turn['text'] ?? null)) {
                    throw new RuntimeException($where.'setiap konteks perlu role tamu/bot dan text.');
                }
            }
            $state = ChatState::restore($state->stage, $state->slots, $turns);
            /** @var array<string, mixed> $args */
            $args = $expected['argumen'] ?? [];
            $group = $data['kelompok'] ?? null;
            $cases[] = ['id' => $id, 'kelompok' => is_string($group) ? $group : null, 'state' => $state, 'teks' => $text, 'fungsi' => (string) $expected['fungsi'], 'argumen' => $args];
        }
        if ($cases === []) {
            throw new RuntimeException('Berkas kasus kosong.');
        }

        return $cases;
    }
}
