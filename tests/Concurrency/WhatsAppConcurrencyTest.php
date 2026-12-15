<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\WhatsApp\WhatsAppConversation;
use App\Domain\WhatsApp\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Uji konkurensi dua pekerja WhatsApp sungguhan pada MariaDB. Dua pesan beruntun dari tamu yang sama diproses serentak
 * oleh dua proses PHP, dengan pekerja pesan pertama dibuat lebih lambat di HTTP Meta. Pesan kedua harus menunggu agar
 * keadaan percakapan tidak tertukar dan balasan kedua tidak menyalip balasan pertama.
 */

const WA_CONCURRENCY_PHONE_ID = '999888';

beforeEach(function (): void {
    $this->artisan('migrate', ['--force' => true]);
    removeWhatsAppConcurrencyData();
    if (! Hotel::query()->whereKey(1)->exists()) {
        Hotel::factory()->create(['id' => 1, 'code' => 'DM', 'is_active' => true]);
    } else {
        Hotel::query()->whereKey(1)->update(['code' => 'DM', 'is_active' => true]);
    }
});

afterEach(function (): void {
    removeWhatsAppConcurrencyData();
});

function removeWhatsAppConcurrencyData(): void
{
    $messageIds = DB::table('whatsapp_messages')->where('phone_number_id', WA_CONCURRENCY_PHONE_ID)->pluck('id');
    DB::table('whatsapp_gemini_calls')->whereIn('message_id', $messageIds)->delete();
    DB::table('whatsapp_messages')->whereIn('id', $messageIds)->delete();
    DB::table('whatsapp_conversations')->where('phone_number_id', WA_CONCURRENCY_PHONE_ID)->delete();
    DB::table('jobs')->where('queue', 'whatsapp')->delete();
}

it('menjaga urutan keadaan percakapan dan pengiriman balasan saat dua worker memproses tamu yang sama bersamaan', function (): void {
    $nowIso = '2026-12-12 09:00';
    $ts = CarbonImmutable::parse($nowIso, 'Asia/Jakarta')->getTimestamp();

    WhatsAppMessage::enqueue(WA_CONCURRENCY_PHONE_ID, 'wamid.conc.1', '6280000000099', $ts, '3');
    WhatsAppMessage::enqueue(WA_CONCURRENCY_PHONE_ID, 'wamid.conc.2', '6280000000099', $ts + 1, '12 Desember');

    $m1 = WhatsAppMessage::query()->where('inbound_id', 'wamid.conc.1')->sole();
    $m2 = WhatsAppMessage::query()->where('inbound_id', 'wamid.conc.2')->sole();

    $logFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wa-conc-log-'.bin2hex(random_bytes(6)).'.jsonl';
    $startFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wa-conc-start-'.bin2hex(random_bytes(6));
    $env = array_merge(getenv(), [
        'APP_ENV' => 'testing',
        'DB_DATABASE' => (string) config('database.connections.mariadb.database'),
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ]);

    // Worker 1 diberi jeda HTTP 350 ms; worker 2 tanpa jeda (0 ms) agar berpotensi menyalip jika tidak dikunci.
    $jobs = [
        [(string) $m1->id, '350', $logFile, $nowIso, $startFile],
        [(string) $m2->id, '0', $logFile, $nowIso, $startFile],
    ];
    $workers = [];
    foreach ($jobs as $args) {
        $process = proc_open([PHP_BINARY, base_path('tests/Support/whatsapp_worker.php'), ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        expect($process)->toBeResource();
        $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2], 'early' => ''];
    }
    foreach ($workers as $i => $worker) {
        $line = fgets($worker['stdout']);
        if ($line !== "ready\n") {
            $workers[$i]['early'] = (string) $line;
        }
    }

    touch($startFile);

    $results = [];
    foreach ($workers as $worker) {
        $output = trim($worker['early'].stream_get_contents($worker['stdout']));
        $errors = (string) stream_get_contents($worker['stderr']);
        $exit = proc_close($worker['process']);
        expect($exit)->toBe(0, "Pekerja WhatsApp gagal (exit {$exit}): {$output} {$errors}");
        $results[] = json_decode($output, true);
    }

    @unlink($startFile);
    $sent = array_map(
        static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
    );
    @unlink($logFile);

    // Balasan pertama harus terkirim sebelum balasan kedua, dan keadaan akhir memuat check-in dari pesan kedua.
    expect($results[0]['state'])->toBe('accepted')
        ->and($results[1]['state'])->toBe('accepted')
        ->and($results[1]['waits'])->toBeGreaterThan(0)
        ->and($sent)->toHaveCount(2)
        ->and($sent[0]['context_id'])->toBe('wamid.conc.1')
        ->and($sent[1]['context_id'])->toBe('wamid.conc.2')
        ->and($sent[0]['body'])->toContain('Tanggal berapa Anda ingin check-in?')
        ->and($sent[1]['body'])->toContain('Tercatat: check-in Sabtu, 12 Desember 2026', 'Sampai tanggal berapa')
        ->and($sent[0]['sent_at'])->toBeLessThan($sent[1]['sent_at']);

    $conversation = WhatsAppConversation::query()->where('phone_number_id', WA_CONCURRENCY_PHONE_ID)->sole();
    expect($conversation)->stage->toBe('collect')->slots->toMatchArray(['check_in' => '2026-12-12', 'ask' => 'check_out']);
});
