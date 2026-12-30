<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\SendWhatsAppReply;
use App\Domain\WhatsApp\WhatsAppConversation;
use App\Domain\WhatsApp\WhatsAppGeminiCall;
use App\Domain\WhatsApp\WhatsAppMessage;
use App\Providers\AppServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config([
        'whatsapp.enabled' => true, 'whatsapp.phone_number_id' => '123456',
        'whatsapp.verify_token' => 'verification-test', 'whatsapp.app_secret' => 'test-secret',
        'whatsapp.access_token' => 'test-access', 'whatsapp.graph_version' => 'v25.0',
    ]);
    Hotel::factory()->create(['id' => 1, 'code' => 'DM', 'mobile_phone' => '085858778888', 'phone' => '(0281) 6574888']);
});

function reliabilityPost(array $entries, ?string $signature = null, bool $includeSignature = true): TestResponse
{
    $raw = json_encode(['object' => 'whatsapp_business_account', 'entry' => $entries], JSON_THROW_ON_ERROR);
    $server = ['CONTENT_TYPE' => 'application/json'];
    if ($includeSignature) {
        $server['HTTP_X_HUB_SIGNATURE_256'] = $signature ?? 'sha256='.hash_hmac('sha256', $raw, 'test-secret');
    }

    return test()->call('POST', '/webhooks/whatsapp', [], [], [], $server, $raw);
}

function reliabilityText(string $id, string $body = 'Halo Dominic', string $sender = '6280000000001'): array
{
    return ['from' => $sender, 'id' => $id, 'timestamp' => (string) now()->getTimestamp(), 'type' => 'text', 'text' => ['body' => $body]];
}

function reliabilityChange(array $messages, array $statuses = [], string $phoneId = '123456', ?string $displayPhone = null): array
{
    $metadata = ['phone_number_id' => $phoneId];
    if ($displayPhone !== null) {
        $metadata['display_phone_number'] = $displayPhone;
    }

    return ['field' => 'messages', 'value' => ['metadata' => $metadata, 'messages' => $messages, 'statuses' => $statuses]];
}

function reliabilityWorkOnce(): void
{
    test()->artisan('queue:work', ['connection' => 'whatsapp', '--queue' => 'whatsapp', '--once' => true, '--sleep' => 0])->assertExitCode(0);
}

// 1. Kirim ulang hanya bila pasti belum sampai ke Meta

it('mengulang galat pra-koneksi dengan jeda dan memakai ulang balasan tanpa memanggil Gemini lagi', function (string $error): void {
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic']);
    $graphCalls = 0;
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [[
            'finishReason' => 'STOP', 'content' => ['parts' => [['functionCall' => ['name' => 'faq', 'args' => ['topic' => 2]]]]],
        ]]]),
        'graph.facebook.com/*' => function () use (&$graphCalls, $error) {
            if (++$graphCalls === 1) {
                return Http::failedConnection($error)(new Request(new GuzzleHttp\Psr7\Request('POST', 'https://graph.facebook.com/v25.0/123456/messages')));
            }

            return Http::response(['messages' => [['id' => 'out.recovered']]]);
        },
    ]);

    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.preconnect', GeminiAssistant::SMOKE)])]]])->assertOk();
    reliabilityWorkOnce();

    $message = WhatsAppMessage::query()->sole();
    expect($message)->state->toBe('pending')->failure_code->toBe('connect_error')->send_attempts->toBe(1)
        ->and($message->reply_text)->toContain('18.00')
        ->and(DB::table('jobs')->count())->toBe(1);

    $this->travel(31)->seconds();
    reliabilityWorkOnce();

    expect($message->refresh())->state->toBe('accepted')->outbound_id->toBe('out.recovered')->send_attempts->toBe(2)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(Http::recorded(fn (Request $r) => str_contains($r->url(), 'generativelanguage')))->toHaveCount(1)
        ->and(Http::recorded(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com')))->toHaveCount(2);
})->with([
    'DNS gagal' => ['cURL error 6: Could not resolve host: graph.facebook.com'],
    'koneksi ditolak' => ['cURL error 7: Failed to connect to graph.facebook.com port 443: Connection refused'],
    'TLS handshake gagal' => ['cURL error 35: OpenSSL SSL_connect: SSL_ERROR_SYSCALL'],
    'timeout membuka koneksi' => ['cURL error 28: Connection timed out after 3001 milliseconds'],
]);

it('menandai gagal setelah batas kirim ulang galat pra-koneksi habis', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::failedConnection('cURL error 7: Failed to connect to graph.facebook.com')]);
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.exhaust')])]]])->assertOk();

    reliabilityWorkOnce();
    $this->travel(31)->seconds();
    reliabilityWorkOnce();
    $this->travel(61)->seconds();
    reliabilityWorkOnce();

    expect(WhatsAppMessage::query()->sole())->state->toBe('failed')->failure_code->toBe('connect_error')->send_attempts->toBe(SendWhatsAppReply::MAX_SEND_ATTEMPTS)
        ->and(DB::table('jobs')->count())->toBe(0);
    Http::assertSentCount(SendWhatsAppReply::MAX_SEND_ATTEMPTS);
});

it('menandai uncertain tanpa kirim ulang untuk timeout sesudah request keluar dan galat 5xx', function (mixed $fake, string $expectedCode): void {
    Http::fake(['graph.facebook.com/*' => $fake]);
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.ambiguous')])]]])->assertOk();

    reliabilityWorkOnce();

    expect(WhatsAppMessage::query()->sole())->state->toBe('uncertain')->failure_code->toBe($expectedCode)->send_attempts->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0);
    Http::assertSentCount(1);
})->with([
    'timeout baca' => [fn () => Http::failedConnection('cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received'), 'connection'],
    'balasan kosong' => [fn () => Http::failedConnection('cURL error 52: Empty reply from server'), 'connection'],
    'putus di tengah' => [fn () => Http::failedConnection('cURL error 56: Recv failure: Connection reset by peer'), 'connection'],
    'HTTP 500' => [fn () => Http::response(['error' => ['message' => 'server error']], 500), 'http_500'],
    'HTTP 502' => [fn () => Http::response([], 502), 'http_502'],
    'HTTP 503' => [fn () => Http::response([], 503), 'http_503'],
]);

// 2. Balasan untuk pesan media (U08)

it('membalas pesan media dengan penjelasan singkat dan tautan admin tanpa mengunduh media atau memanggil Gemini (U08)', function (string $type, array $extra): void {
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic']);
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);

    // Siapkan isian percakapan sebelumnya agar terbukti tidak terhapus saat tamu mengirim media.
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.prev', '3')])]]])->assertOk();
    reliabilityWorkOnce();

    $media = array_merge(['from' => '6280000000001', 'id' => 'wamid.media.'.$type, 'timestamp' => (string) now()->getTimestamp(), 'type' => $type], $extra);
    reliabilityPost([['changes' => [reliabilityChange([$media])]]])->assertOk();
    reliabilityWorkOnce();

    $row = WhatsAppMessage::query()->where('inbound_id', 'wamid.media.'.$type)->sole();
    expect($row)->state->toBe('accepted')->message_type->toBe($type)->reply_action->toBe('unsupported_media')->inbound_text->toBeNull()
        ->and($row->reply_text)->toContain('saat ini saya hanya bisa membaca pesan teks', '*menu*', 'https://wa.me/6285858778888?text=')
        ->and(WhatsAppConversation::query()->sole()->stage)->toBe('collect')
        ->and(WhatsAppGeminiCall::query()->count())->toBe(0);

    // Caption atau data media (termasuk nomor pribadi di caption) tidak pernah disimpan atau dikirim ke Gemini.
    expect(json_encode(DB::table('whatsapp_messages')->get(), JSON_THROW_ON_ERROR))->not->toContain('081234567890')->not->toContain('media-secret-id');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') || str_contains($r->url(), 'media-secret-id'));
})->with([
    'foto dengan caption' => ['image', ['image' => ['id' => 'media-secret-id', 'mime_type' => 'image/jpeg', 'caption' => 'Bukti transfer 081234567890']]],
    'stiker' => ['sticker', ['sticker' => ['id' => 'media-secret-id', 'mime_type' => 'image/webp']]],
    'voice note' => ['audio', ['audio' => ['id' => 'media-secret-id', 'mime_type' => 'audio/ogg', 'voice' => true]]],
    'lokasi' => ['location', ['location' => ['latitude' => -7.424, 'longitude' => 109.239]]],
    'dokumen' => ['document', ['document' => ['id' => 'media-secret-id', 'filename' => 'ktp.pdf']]],
    'video' => ['video', ['video' => ['id' => 'media-secret-id', 'mime_type' => 'video/mp4']]],
    'kontak' => ['contacts', ['contacts' => [['name' => ['formatted_name' => 'Tamu']]]]],
]);

it('tetap mengabaikan reaksi dan mencegah tautan melingkar pada balasan media', function (): void {
    Hotel::query()->whereKey(1)->update(['mobile_phone' => '+1 555 010 0199', 'staff_whatsapp_number' => '0811 2222 3333']);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'out.media2']]])]);

    $reaction = ['from' => '6280000000001', 'id' => 'wamid.react', 'timestamp' => (string) now()->getTimestamp(), 'type' => 'reaction', 'reaction' => ['emoji' => '👍']];
    $photo = ['from' => '6280000000001', 'id' => 'wamid.photo', 'timestamp' => (string) now()->getTimestamp(), 'type' => 'image', 'image' => ['id' => 'img.1']];
    reliabilityPost([['changes' => [reliabilityChange([$reaction, $photo], displayPhone: '+1 555-010-0199')]]])->assertOk();
    reliabilityWorkOnce();

    expect(WhatsAppMessage::query()->pluck('inbound_id')->all())->toBe(['wamid.photo'])
        ->and(WhatsAppMessage::query()->sole()->reply_text)->toContain('saat ini saya hanya bisa membaca pesan teks', '(0281) 6574888')
        ->not->toContain('wa.me')->not->toContain('0811 2222 3333');
});

// 3. Masa simpan data (whatsapp:prune)

it('membersihkan isi percakapan dan pesan sambil menjaga kunci deduplikasi minimal 7 hari', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 04:00', 'Asia/Jakarta'));
    config(['whatsapp.retention.content_days' => 7, 'whatsapp.retention.dedup_days' => 14, 'whatsapp.retention.trace_days' => 14]);
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);

    // Pesan 1: 20 hari lalu (lewat retensi deduplikasi & jejak -> harus dihapus total).
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00', 'Asia/Jakarta'));
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.old20', 'Halo', '6280000000020')])]]])->assertOk();
    reliabilityWorkOnce();
    $old20 = WhatsAppMessage::query()->where('inbound_id', 'wamid.old20')->sole();
    WhatsAppGeminiCall::record($old20->id, [
        'model' => GeminiAssistant::MODEL, 'model_version' => GeminiAssistant::MODEL, 'prompt' => GeminiAssistant::PROMPT,
        'tools' => 'dm-tools-v1', 'status' => 'ok', 'function' => 'faq', 'args' => ['topic' => 1], 'requests' => 1,
        'prompt_tokens' => 500, 'output_tokens' => 10, 'total_tokens' => 510, 'elapsed_ms' => 400,
    ]);

    // Pesan 2: 9 hari lalu (lewat retensi isi 7 hari, masih di dalam jendela deduplikasi 14 hari).
    $this->travelTo(CarbonImmutable::parse('2026-12-06 09:00', 'Asia/Jakarta'));
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.mid9', 'Halo', '6280000000009')])]]])->assertOk();
    reliabilityWorkOnce();

    // Pesan 3: 2 hari lalu (masih segar -> tidak tersentuh).
    $this->travelTo(CarbonImmutable::parse('2026-12-13 09:00', 'Asia/Jakarta'));
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.fresh2', 'Halo', '6280000000002')])]]])->assertOk();
    reliabilityWorkOnce();

    // Pesan 4: masih pending dari 10 hari lalu (tidak boleh dihapus/dikosongkan saat masih pending).
    $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00', 'Asia/Jakarta'));
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.pending10', 'Halo', '6280000000010')])]]])->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-12-15 04:00', 'Asia/Jakarta'));
    // Dry-run tidak mengubah data.
    $this->artisan('whatsapp:prune', ['--dry-run' => true])
        ->expectsOutputToContain('[dry-run]')
        ->assertSuccessful();
    expect(WhatsAppMessage::query()->count())->toBe(4);

    // Eksekusi pembersihan nyata.
    $this->artisan('whatsapp:prune')->assertSuccessful();

    // Pesan 20 hari lalu & jejak Gemini terhapus.
    expect(WhatsAppMessage::query()->where('inbound_id', 'wamid.old20')->exists())->toBeFalse()
        ->and(WhatsAppGeminiCall::query()->count())->toBe(0);

    // Pesan 9 hari lalu: recipient & reply_text kosong, tapi kunci deduplikasi tetap ada dan percakapannya terhapus.
    $mid9 = WhatsAppMessage::query()->where('inbound_id', 'wamid.mid9')->sole();
    expect($mid9)->recipient->toBeNull()->inbound_text->toBeNull()->reply_text->toBeNull()->conversation_id->toBeNull()
        ->and(WhatsAppConversation::query()->where('sender_hash', WhatsAppConversation::senderHash('6280000000009'))->exists())->toBeFalse();

    // Webhook ulang untuk pesan 9 hari lalu tetap terdeteksi duplikat dan tidak membuat job baru.
    $jobsBefore = DB::table('jobs')->count();
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.mid9', 'Halo', '6280000000009')])]]])->assertOk();
    expect(DB::table('jobs')->count())->toBe($jobsBefore);

    // Pesan 2 hari lalu & pesan pending tidak terhapus.
    expect(WhatsAppMessage::query()->where('inbound_id', 'wamid.fresh2')->sole()->reply_text)->not->toBeNull()
        ->and(WhatsAppMessage::query()->where('inbound_id', 'wamid.pending10')->sole()->state)->toBe('pending');
});

it('memaksa batas minimal 7 hari untuk kunci deduplikasi dan mendaftarkan jadwal whatsapp:prune', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Asia/Jakarta'));
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'out.dedup']]])]);
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.day5')])]]])->assertOk();
    reliabilityWorkOnce();

    // Sekalipun konfigurasi diisi 2 hari, kunci deduplikasi tetap dijaga minimal 7 hari.
    $this->travelTo(CarbonImmutable::parse('2026-12-15 04:00', 'Asia/Jakarta'));
    config(['whatsapp.retention.content_days' => 2, 'whatsapp.retention.dedup_days' => 2, 'whatsapp.retention.trace_days' => 2]);
    $this->artisan('whatsapp:prune')->expectsOutputToContain('deduplikasi 7 hari')->assertSuccessful();

    $row = WhatsAppMessage::query()->where('inbound_id', 'wamid.day5')->sole();
    expect($row->recipient)->toBeNull()->and($row->inbound_id)->toBe('wamid.day5');

    $events = collect(app(Schedule::class)->events())->map->command;
    expect($events->contains(fn (?string $cmd) => $cmd !== null && str_contains($cmd, 'whatsapp:prune')))->toBeTrue();
});

// 4. Skenario U06 dan U07

it('memenuhi skenario U06: webhook ulang, payload majemuk pesan dan status, serta tanda tangan salah atau hilang', function (): void {
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);

    $payload = [['changes' => [reliabilityChange(
        [reliabilityText('wamid.u06.1', 'Halo', '6280000000011'), reliabilityText('wamid.u06.2', '2', '6280000000012')],
        [['id' => 'out.unknown', 'status' => 'sent'], ['id' => 'out.unknown', 'status' => 'delivered']],
    )]]];

    // Tanda tangan hilang dan tanda tangan salah ditolak tanpa efek samping.
    reliabilityPost($payload, includeSignature: false)->assertForbidden();
    reliabilityPost($payload, signature: 'sha256=invalid')->assertForbidden();
    expect(WhatsAppMessage::query()->count())->toBe(0)->and(DB::table('jobs')->count())->toBe(0);

    // Payload sah dikirim dua kali sebelum worker berjalan.
    reliabilityPost($payload)->assertOk();
    reliabilityPost($payload)->assertOk();
    expect(WhatsAppMessage::query()->count())->toBe(2)->and(DB::table('jobs')->count())->toBe(2);

    reliabilityWorkOnce();
    reliabilityWorkOnce();
    Http::assertSentCount(2);

    // Payload yang sama beserta status lanjutan dikirim ulang sesudah worker selesai.
    $replay = [['changes' => [reliabilityChange(
        [reliabilityText('wamid.u06.1', 'Halo', '6280000000011')],
        [
            ['id' => 'out.wamid.u06.1', 'status' => 'delivered'],
            ['id' => 'out.wamid.u06.2', 'status' => 'failed', 'errors' => [['code' => 130497]]],
        ],
    )]]];
    reliabilityPost($replay)->assertOk();
    expect(DB::table('jobs')->count())->toBe(0)
        ->and(WhatsAppMessage::query()->where('inbound_id', 'wamid.u06.1')->sole()->state)->toBe('delivered')
        ->and(WhatsAppMessage::query()->where('inbound_id', 'wamid.u06.2')->sole())->state->toBe('failed')->failure_code->toBe('130497');
    Http::assertSentCount(2);
});

it('memenuhi skenario U07: worker berhenti, terhenti saat sending, lewat 24 jam, dan saklar nonaktif', function (): void {
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);

    // A. Worker mati saat job sudah masuk antrean (belum sempat kirim): pekerjaan tetap tersimpan dan pulih saat worker hidup lagi.
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.u07.recover', 'Halo', '6280000000031')])]]])->assertOk();
    DB::table('jobs')->update(['reserved_at' => now()->subSeconds(95)->getTimestamp()]);
    reliabilityWorkOnce();
    expect(WhatsAppMessage::query()->where('inbound_id', 'wamid.u07.recover')->sole()->state)->toBe('accepted');

    // B. Worker mati di tengah pengiriman (state sudah "sending"): percobaan berikutnya menandai uncertain tanpa kirim ulang.
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.u07.sending', 'Halo', '6280000000032')])]]])->assertOk();
    $midSend = WhatsAppMessage::query()->where('inbound_id', 'wamid.u07.sending')->sole();
    WhatsAppMessage::query()->whereKey($midSend->id)->update(['state' => 'sending']);
    reliabilityWorkOnce();
    expect($midSend->refresh())->state->toBe('uncertain')->failure_code->toBe('worker_interrupted');
    Http::assertSentCount(1);

    // C. Saklar WHATSAPP_ENABLED=false menghentikan pengiriman dan tidak mengirim terlambat ketika dihidupkan kembali.
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.u07.off', 'Halo', '6280000000033')])]]])->assertOk();
    config(['whatsapp.enabled' => false]);
    reliabilityWorkOnce();
    $off = WhatsAppMessage::query()->where('inbound_id', 'wamid.u07.off')->sole();
    expect($off)->state->toBe('skipped')->failure_code->toBe('disabled');
    config(['whatsapp.enabled' => true]);
    app()->call([new SendWhatsAppReply($off->id), 'handle']);
    expect($off->refresh()->state)->toBe('skipped');
    Http::assertSentCount(1);

    // D. Lewat 24 jam: tidak ada balasan bebas.
    reliabilityPost([['changes' => [reliabilityChange([reliabilityText('wamid.u07.24h', 'Halo', '6280000000034')])]]])->assertOk();
    $this->travel(25)->hours();
    reliabilityWorkOnce();
    expect(WhatsAppMessage::query()->where('inbound_id', 'wamid.u07.24h')->sole())->state->toBe('skipped')->failure_code->toBe('window_closed');
    Http::assertSentCount(1);
});

// 5. Urutan kirim pada beberapa worker

it('menahan pesan kedua dari tamu yang sama sementara pesan pertama masih diproses dan tidak memblokir tamu lain', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Jakarta'));
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);

    reliabilityPost([['changes' => [reliabilityChange([
        reliabilityText('wamid.seq.1', '3', '6280000000041'),
        reliabilityText('wamid.seq.2', '12 Desember', '6280000000041'),
        reliabilityText('wamid.other.1', 'Halo', '6280000000042'),
    ])]]])->assertOk();

    $m1 = WhatsAppMessage::query()->where('inbound_id', 'wamid.seq.1')->sole();
    $m2 = WhatsAppMessage::query()->where('inbound_id', 'wamid.seq.2')->sole();
    $other = WhatsAppMessage::query()->where('inbound_id', 'wamid.other.1')->sole();

    // Simulasikan worker kedua mengambil M2 lebih dulu selagi M1 masih pending: M2 tidak boleh menyalip.
    app()->call([new SendWhatsAppReply($m2->id), 'handle']);
    expect($m2->refresh())->state->toBe('pending')->reply_text->toBeNull()
        ->and(WhatsAppConversation::query()->whereKey($m1->conversation_id)->sole()->stage)->toBe('menu');
    Http::assertNothingSent();

    // Tamu lain tidak terblokir oleh M1 yang masih pending.
    app()->call([new SendWhatsAppReply($other->id), 'handle']);
    expect($other->refresh()->state)->toBe('accepted');
    Http::assertSentCount(1);

    // Simulasikan M1 sedang "sending": M2 tetap menunggu.
    WhatsAppMessage::query()->whereKey($m1->id)->update(['state' => 'sending']);
    app()->call([new SendWhatsAppReply($m2->id), 'handle']);
    expect($m2->refresh()->state)->toBe('pending');
    Http::assertSentCount(1);

    // Kembalikan M1 ke pending, jalankan M1 lalu M2: urutan dan konteks percakapan terjaga.
    WhatsAppMessage::query()->whereKey($m1->id)->update(['state' => 'pending']);
    app()->call([new SendWhatsAppReply($m1->id), 'handle']);
    app()->call([new SendWhatsAppReply($m2->id), 'handle']);

    $sentOrder = Http::recorded(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com'))
        ->map(fn (array $pair) => $pair[0]['context']['message_id'])->values()->all();
    expect($sentOrder)->toBe(['wamid.other.1', 'wamid.seq.1', 'wamid.seq.2'])
        ->and($m1->refresh()->reply_text)->toContain('Tanggal berapa Anda ingin check-in?')
        ->and($m2->refresh()->reply_text)->toContain('Tercatat: check-in Sabtu, 12 Desember 2026', 'Sampai tanggal berapa')
        ->and(WhatsAppConversation::query()->whereKey($m1->conversation_id)->sole()->slots)->toMatchArray(['check_in' => '2026-12-12', 'ask' => 'check_out']);
});

// 6. Log tanpa data tamu

it('tidak mencatat nomor dan pesan tamu di log atau failed_jobs saat database gagal (U11)', function (): void {
    // Seperti server yang php.ini-nya mencatat argumen fungsi: aplikasi harus mematikannya sendiri saat mulai.
    ini_set('zend.exception_ignore_args', '0');
    (new AppServiceProvider(app()))->boot();

    $log = storage_path('framework/testing/whatsapp-'.Str::random(12).'.log');
    config(['logging.default' => 'uji', 'logging.channels.uji' => ['driver' => 'single', 'path' => $log]]);
    $broken = 'insert into `whatsapp_messages`';
    DB::beforeExecuting(function (string $query) use (&$broken): void {
        if ($broken !== null && str_starts_with($query, $broken)) {
            throw new RuntimeException('Simulasi database terputus');
        }
    });
    $post = fn (): TestResponse => reliabilityPost([['changes' => [
        reliabilityChange([reliabilityText('wamid.log', 'Nomor saya 0812 3456 7890', '6281299990000')]),
    ]]]);

    try {
        // Gagal saat pesan disimpan.
        $post()->assertStatus(500);

        // Gagal saat balasan disusun, sampai job berhenti permanen.
        $broken = null;
        $post()->assertOk();
        $broken = 'select * from `hotels`';
        foreach (range(1, 3) as $attempt) {
            reliabilityWorkOnce();
        }
        $broken = null;
        $logged = File::get($log);
        $failed = DB::table('failed_jobs')->sole()->exception;
    } finally {
        File::delete($log);
    }

    // Jejak galat tetap tercatat lengkap, hanya tanpa isi argumennya.
    expect($logged)->toContain('Simulasi database terputus', 'WhatsAppMessage::enqueue(', 'ChatEngine->respond(')
        ->and($failed)->toContain('Simulasi database terputus', 'ChatEngine->respond(');
    foreach ([$logged, $failed] as $written) {
        expect($written)->not->toContain('6281299990000')->not->toContain('Nomor saya')->not->toContain('0812');
    }
});
