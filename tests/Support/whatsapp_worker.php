<?php

/*
 * Pekerja uji konkurensi WhatsApp (tests/Concurrency/WhatsAppConcurrencyTest.php). Menyiapkan Laravel, memalsukan
 * pengiriman ke Graph API dengan jeda tertentu, menulis "ready", menunggu berkas mulai agar dua pekerja berjalan
 * serentak, lalu menjalankan SendWhatsAppReply sampai pesan ini tidak lagi "pending".
 *
 * Argumen: id pesan, jeda kirim HTTP (ms), berkas log urutan kirim (NDJSON), waktu WIB uji, berkas mulai.
 */

declare(strict_types=1);

use App\Domain\WhatsApp\SendWhatsAppReply;
use App\Domain\WhatsApp\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $messageId, $delayMs, $logFile, $nowIso, $startFile] = $argv;
$id = (int) $messageId;
$delay = (int) $delayMs;

Carbon::setTestNow(CarbonImmutable::parse($nowIso, 'Asia/Jakarta'));
config([
    'whatsapp.enabled' => true,
    'whatsapp.phone_number_id' => '999888',
    'whatsapp.access_token' => 'test-access',
    'whatsapp.graph_version' => 'v25.0',
    'whatsapp.gemini_demo' => false,
]);

Http::fake([
    'graph.facebook.com/*' => function (Request $request) use ($delay, $logFile, $id) {
        if ($delay > 0) {
            usleep($delay * 1000);
        }
        $entry = json_encode([
            'message_id' => $id,
            'context_id' => $request['context']['message_id'] ?? null,
            'body' => $request['text']['body'] ?? '',
            'sent_at' => microtime(true),
        ], JSON_THROW_ON_ERROR);
        file_put_contents($logFile, $entry."\n", FILE_APPEND | LOCK_EX);

        return Http::response(['messages' => [['id' => 'out.'.$id]]]);
    },
]);

fwrite(STDOUT, "ready\n");

$deadline = microtime(true) + 30;
while (! file_exists($startFile) && microtime(true) < $deadline) {
    usleep(1000);
}

$waits = 0;
$loopDeadline = microtime(true) + 15;
while (microtime(true) < $loopDeadline) {
    $app->call([new SendWhatsAppReply($id), 'handle']);
    $state = WhatsAppMessage::query()->whereKey($id)->value('state');
    if ($state !== 'pending') {
        break;
    }
    $waits++;
    usleep(50_000);
}

$row = WhatsAppMessage::query()->findOrFail($id);
fwrite(STDOUT, (string) json_encode([
    'message_id' => $id,
    'waits' => $waits,
    'state' => $row->state,
    'reply_action' => $row->reply_action,
]));
