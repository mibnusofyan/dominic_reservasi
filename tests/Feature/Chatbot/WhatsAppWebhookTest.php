<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\SendWhatsAppReply;
use App\Domain\WhatsApp\WhatsAppConversation;
use App\Domain\WhatsApp\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config([
        'whatsapp.enabled' => true, 'whatsapp.phone_number_id' => '123456',
        'whatsapp.verify_token' => 'verification-test', 'whatsapp.app_secret' => 'test-secret',
        'whatsapp.access_token' => 'test-access', 'whatsapp.graph_version' => 'v25.0',
    ]);
    Hotel::factory()->create(['id' => 1, 'code' => 'DM']);
});

function waText(string $id, string $sender = '6280000000001'): array
{
    return ['from' => $sender, 'id' => $id, 'timestamp' => (string) now()->getTimestamp(), 'type' => 'text', 'text' => ['body' => 'Halo dari penguji sintetis']];
}

function waChange(array $messages, array $statuses = [], string $phoneId = '123456'): array
{
    return ['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => $phoneId], 'messages' => $messages, 'statuses' => $statuses]];
}

function waPost(array $entries, ?string $signature = null): TestResponse
{
    $raw = json_encode(['object' => 'whatsapp_business_account', 'entry' => $entries], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

    return test()->call('POST', '/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $raw, 'test-secret'),
    ], $raw);
}

function waWorkOnce(): void
{
    test()->artisan('queue:work', ['connection' => 'whatsapp', '--queue' => 'whatsapp', '--once' => true, '--sleep' => 0])->assertExitCode(0);
}

it('meneruskan skenario sintetis ke Gemini melalui worker dan mengirim fakta FAQ resmi', function (): void {
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic']);
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [[
            'finishReason' => 'STOP', 'content' => ['parts' => [['functionCall' => ['name' => 'faq', 'args' => ['topic' => 2]]]]],
        ]]]),
        'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'out.demo']]]),
    ]);
    $input = waText('wamid.demo');
    $input['text']['body'] = GeminiAssistant::SMOKE;
    waPost([['changes' => [waChange([$input])]]])->assertOk();
    waWorkOnce();
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com') && str_contains($r['text']['body'], '18.00'));
    $this->assertDatabaseHas('whatsapp_messages', ['inbound_id' => 'wamid.demo', 'state' => 'accepted']);
});

it('menyusun balasan sebelum mengirim sehingga galat saat menyusun diulang tanpa status uncertain', function (): void {
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic']);
    $calls = 0;
    Http::fake([
        'generativelanguage.googleapis.com/*' => function () use (&$calls) {
            if (++$calls === 1) {
                throw new RuntimeException('Simulasi galat saat menyusun balasan');
            }

            return Http::response(['candidates' => [[
                'finishReason' => 'STOP', 'content' => ['parts' => [['functionCall' => ['name' => 'faq', 'args' => ['topic' => 2]]]]],
            ]]]);
        },
        'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'out.plan']]]),
    ]);
    $input = waText('wamid.plan');
    $input['text']['body'] = GeminiAssistant::SMOKE;
    waPost([['changes' => [waChange([$input])]]])->assertOk();

    // Meta belum dihubungi, jadi pesan tetap "pending" dan job menunggu percobaan berikutnya.
    waWorkOnce();
    $this->assertDatabaseHas('whatsapp_messages', ['inbound_id' => 'wamid.plan', 'state' => 'pending', 'failure_code' => null, 'reply_text' => null])
        ->assertDatabaseCount('jobs', 1);
    // Teks tamu tetap tersimpan terenkripsi sampai balasan berhasil disusun.
    expect(WhatsAppMessage::query()->sole()->inbound_text)->toBe(GeminiAssistant::SMOKE);

    waWorkOnce();
    expect(Http::recorded(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com')))->toHaveCount(1)
        ->and(WhatsAppMessage::query()->sole())->state->toBe('accepted')->outbound_id->toBe('out.plan')
        ->reply_text->toContain('18.00')->reply_action->toBe('gemini_faq')->inbound_text->toBeNull();
    $this->assertDatabaseCount('jobs', 0);
});

it('menjawab verifikasi Meta sebagai teks tanpa sesi atau subdomain hotel', function (): void {
    $url = 'http://demo.example.test/webhooks/whatsapp?hub.mode=subscribe&hub.challenge=0009123&hub.verify_token=';
    $this->get($url.'verification-test')->assertOk()->assertContent('0009123')->assertCookieMissing(config('session.cookie'));
    $this->get($url.'wrong')->assertForbidden()->assertContent('');
    $this->get(str_replace('subscribe', 'unsubscribe', $url).'verification-test')->assertForbidden();
    config(['whatsapp.enabled' => false]);
    $this->get($url.'verification-test')->assertNotFound();
    waPost([])->assertNotFound();
});

it('menolak signature untuk body lain sebelum menyimpan atau mengantrekan pesan', function (): void {
    waPost([['changes' => [waChange([waText('wamid.test')])]]], 'sha256='.hash_hmac('sha256', '{}', 'test-secret'))->assertForbidden()->assertContent('');
    $this->assertDatabaseCount('whatsapp_messages', 0)->assertDatabaseCount('jobs', 0);
    Http::assertNothingSent();
});

it('memproses seluruh batch dan menjaga satu job dan satu balasan untuk setiap ID unik', function (): void {
    $entries = [
        ['changes' => [waChange([waText('wamid.foreign')], phoneId: '999999'), waChange([waText('wamid.A')])]],
        ['changes' => [waChange([waText('wamid.a', '6280000000002'), waText('wamid.A')])]],
    ];
    waPost($entries)->assertOk();
    waPost($entries)->assertOk();
    $this->assertDatabaseCount('whatsapp_messages', 2)->assertDatabaseCount('jobs', 2);
    expect(DB::table('whatsapp_messages')->value('recipient'))->not->toContain('628000000000');
    expect(DB::table('jobs')->value('payload'))->not->toContain('628000000000')->not->toContain('Halo dari penguji');
    Http::fake(['https://graph.facebook.com/v25.0/123456/messages' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);
    waWorkOnce();
    waWorkOnce();
    waPost($entries)->assertOk();
    Http::assertSentCount(2);
    foreach (['wamid.A' => '6280000000001', 'wamid.a' => '6280000000002'] as $id => $to) {
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->hasHeader('Authorization', 'Bearer test-access')
            && $r['context']['message_id'] === $id && $r['to'] === $to && str_contains($r['text']['body'], '3. Cek harga dan ketersediaan'));
        $this->assertDatabaseHas('whatsapp_messages', ['inbound_id' => $id, 'state' => 'accepted', 'outbound_id' => 'out.'.$id]);
    }
    $this->assertDatabaseCount('jobs', 0)->assertDatabaseCount('bookings', 0);
});

it('mengembalikan 500 dan membatalkan pencatatan bila job gagal dipersistenkan', function (): void {
    Queue::shouldReceive('connection')->with('whatsapp')->once()->andThrow(new RuntimeException('Simulasi antrean gagal'));
    waPost([['changes' => [waChange([waText('wamid.retry')])]]])->assertStatus(500)->assertContent('');
    $this->assertDatabaseCount('whatsapp_messages', 0);
});

it('membalas ke identitas bisnis Meta ketika nomor telepon disembunyikan', function (): void {
    $message = waText('wamid.bsuid');
    unset($message['from']);
    $message['from_user_id'] = 'ID.TestUser123';
    waPost([['changes' => [waChange([$message])]]])->assertOk();
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.reply']]])]);
    waWorkOnce();
    Http::assertSent(fn (Request $r) => $r['recipient'] === 'ID.TestUser123' && ! isset($r['to']));
});

it('mengabaikan pesan nonteks, nomor lain dan hotel Dominic yang tidak aktif', function (): void {
    waPost([['changes' => [waChange([['type' => 'image']]), waChange([waText('wamid.other')], phoneId: '999')]]])->assertOk();
    Hotel::query()->whereKey(1)->update(['is_active' => false]);
    waPost([['changes' => [waChange([waText('wamid.inactive')])]]])->assertOk();
    $this->assertDatabaseCount('jobs', 0)->assertDatabaseCount('whatsapp_messages', 0);
});

it('menerima waktu pesan yang sedikit lebih maju dari jam server dan mengabaikan waktu yang jauh di depan', function (): void {
    $this->freezeTime();
    $ahead = waText('wamid.ahead');
    $ahead['timestamp'] = (string) now()->addSeconds(90)->getTimestamp();
    $future = waText('wamid.future');
    $future['timestamp'] = (string) now()->addMinutes(6)->getTimestamp();
    waPost([['changes' => [waChange([$ahead, $future])]]])->assertOk();
    // Jendela 24 jam dihitung dari waktu terima server, bukan dari waktu Meta yang lebih maju.
    expect(WhatsAppMessage::query()->sole())->inbound_id->toBe('wamid.ahead')->guest_timestamp->toBe(now()->getTimestamp());
    $this->assertDatabaseCount('jobs', 1);
});

it('memeriksa ulang kanal, hotel dan jendela layanan di worker', function (string $condition, string $reason): void {
    waPost([['changes' => [waChange([waText('wamid.guard')])]]])->assertOk();
    match ($condition) {
        'expired' => $this->travel(24)->hours(),
        'disabled' => config(['whatsapp.enabled' => false]),
        'changed' => config(['whatsapp.phone_number_id' => '999999']),
        'inactive' => Hotel::query()->whereKey(1)->update(['is_active' => false]),
    };
    waWorkOnce();
    Http::assertNothingSent();
    $this->assertDatabaseHas('whatsapp_messages', ['state' => 'skipped', 'failure_code' => $reason, 'inbound_text' => null, 'reply_text' => null]);
})->with([['expired', 'window_closed'], ['disabled', 'disabled'], ['changed', 'channel_inactive'], ['inactive', 'channel_inactive']]);

it('menerima status dini atau terlambat bersama pesan baru tanpa balasan tambahan', function (): void {
    waPost([['changes' => [waChange([waText('wamid.first')])]]])->assertOk();
    $message = WhatsAppMessage::query()->sole();
    $status = ['id' => 'wamid.reply', 'status' => 'delivered', 'biz_opaque_callback_data' => 'dm-reply-'.$message->id];
    Http::fake(function () use ($status) {
        waPost([['changes' => [waChange([waText('wamid.second')], [$status])]]])->assertOk();

        return Http::response(['messages' => [['id' => 'wamid.reply']]]);
    });
    waWorkOnce();
    waPost([['changes' => [waChange([], [['id' => 'wamid.reply', 'status' => 'sent']])]]])->assertOk();
    expect($message->refresh()->state)->toBe('delivered');
    waPost([['changes' => [waChange([], [['id' => 'wamid.reply', 'status' => 'read']])]]])->assertOk();
    expect($message->refresh()->state)->toBe('read');
    $this->assertDatabaseCount('jobs', 1);
    Http::assertSentCount(1);
});

it('menahan kiriman yang mungkin diterima saat timeout meskipun ada event ulang', function (): void {
    $entries = [['changes' => [waChange([waText('wamid.timeout')])]]];
    waPost($entries)->assertOk();
    Http::fake(['*' => Http::failedConnection('cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received')]);
    waWorkOnce();
    $message = WhatsAppMessage::query()->sole();
    expect($message->state)->toBe('uncertain')->and($message->failure_code)->toBe('connection');
    waPost($entries)->assertOk();
    $this->assertDatabaseCount('jobs', 0);
    app()->call([new SendWhatsAppReply($message->id), 'handle']);
    expect($message->refresh()->state)->toBe('uncertain');
});

it('mengulang penolakan 429 dengan jeda dan menandai hasil setelah dicoba lagi', function (): void {
    waPost([['changes' => [waChange([waText('wamid.limited')])]]])->assertOk();
    Http::fakeSequence()->push([], 429)->push(['messages' => [['id' => 'wamid.recovered']]]);
    waWorkOnce();
    $this->assertDatabaseCount('jobs', 1)->assertDatabaseHas('whatsapp_messages', ['state' => 'pending']);
    $this->travel(31)->seconds();
    waWorkOnce();
    $this->assertDatabaseCount('jobs', 0)->assertDatabaseHas('whatsapp_messages', ['state' => 'accepted', 'outbound_id' => 'wamid.recovered']);
    Http::assertSentCount(2);
});

/** Mengirim satu teks dari pengirim tertentu lalu menjalankan worker sekali. */
function waSay(string $id, string $body, string $sender = '6280000000001'): void
{
    $message = waText($id, $sender);
    $message['text']['body'] = $body;
    waPost([['changes' => [waChange([$message])]]])->assertOk();
    waWorkOnce();
}

/** Isi balasan yang dikirim ke Graph API untuk satu pesan masuk. */
function waReplyTo(string $id): string
{
    $request = Http::recorded(fn (Request $r): bool => str_contains($r->url(), 'graph.facebook.com') && $r['context']['message_id'] === $id)->first()[0] ?? null;

    return $request instanceof Request ? (string) $request['text']['body'] : '';
}

it('menyimpan isian lintas pesan untuk setiap pengirim tanpa berbagi konteks', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Jakarta'));
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);
    waSay('wamid.a1', '3');
    waSay('wamid.b1', '12 Desember', '6280000000002');
    waSay('wamid.a2', '12-14 Desember');

    expect(waReplyTo('wamid.a1'))->toContain('Tanggal berapa Anda ingin check-in?')
        ->and(waReplyTo('wamid.b1'))->toContain('Tercatat: check-in Sabtu, 12 Desember 2026.', 'Sampai tanggal berapa')
        ->and(waReplyTo('wamid.a2'))->toContain('check-out Senin, 14 Desember 2026', 'Berapa kamar');
    $first = WhatsAppConversation::query()->where('sender_hash', WhatsAppConversation::senderHash('6280000000001'))->sole();
    $second = WhatsAppConversation::query()->where('sender_hash', WhatsAppConversation::senderHash('6280000000002'))->sole();
    expect($first)->stage->toBe('collect')->slots->toMatchArray(['check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'ask' => 'rooms'])
        ->and($second->slots)->toMatchArray(['check_in' => '2026-12-12', 'ask' => 'check_out'])->not->toHaveKey('check_out')
        ->and(WhatsAppMessage::query()->pluck('reply_action')->all())->toBe(['collect', 'collect', 'collect'])
        ->and(WhatsAppMessage::query()->whereNotNull('inbound_text')->count())->toBe(0);
    // Tabel percakapan hanya memuat HMAC pengirim, bukan nomornya.
    expect(json_encode(DB::table('whatsapp_conversations')->get(), JSON_THROW_ON_ERROR))->not->toContain('6280000000001')->not->toContain('6280000000002');
});

it('menyimpan teks tamu terenkripsi hanya sampai balasan disusun', function (): void {
    waPost([['changes' => [waChange([waText('wamid.private')])]]])->assertOk();
    expect(DB::table('whatsapp_messages')->value('inbound_text'))->toBeString()->not->toContain('Halo dari penguji')
        ->and(WhatsAppMessage::query()->sole()->inbound_text)->toBe('Halo dari penguji sintetis');

    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'out.private']]])]);
    waWorkOnce();
    expect(DB::table('whatsapp_messages')->value('inbound_text'))->toBeNull()
        ->and(WhatsAppMessage::query()->sole())->reply_action->toBe('menu')->reply_text->toContain('4. Hubungi admin');
});

it('memulai percakapan dari menu lagi sesudah 24 jam tanpa pesan', function (): void {
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);
    waSay('wamid.day1', '3');
    waSay('wamid.day1b', 'besok');
    $this->travel(25)->hours();
    waSay('wamid.day2', '2 malam');

    // Tanpa pengaturan ulang, "2 malam" akan melengkapi tanggal check-out dari isian kemarin.
    expect(waReplyTo('wamid.day2'))->toContain('Tercatat: 2 malam.', 'Tanggal berapa Anda ingin check-in?')
        ->and(WhatsAppConversation::query()->sole()->slots)->toBe(['nights' => 2, 'ask' => 'check_in']);
});

it('tidak menautkan admin ke nomor bot sendiri', function (): void {
    Hotel::query()->whereKey(1)->update(['mobile_phone' => '+1 555 010 0199', 'phone' => '(0281) 6574888', 'staff_whatsapp_number' => '0811 2222 3333']);
    $change = waChange([array_replace(waText('wamid.circle'), ['text' => ['body' => 'admin']])]);
    $change['value']['metadata']['display_phone_number'] = '+1 555-010-0199';
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'out.circle']]])]);
    waPost([['changes' => [$change]]])->assertOk();
    waWorkOnce();

    expect(WhatsAppConversation::query()->sole()->business_phone)->toBe('15550100199')
        ->and(waReplyTo('wamid.circle'))->not->toContain('wa.me')->not->toContain('0811 2222 3333')->toContain('telepon (0281) 6574888')
        ->and(WhatsAppMessage::query()->sole()->reply_action)->toBe('admin');
});

it('menampilkan aksi balasan di whatsapp:status tanpa nomor atau teks tamu', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'out.status']]])]);
    waSay('wamid.status', 'Halo Dominic');

    $this->artisan('whatsapp:status')
        ->expectsOutputToContain('Aksi')
        ->expectsOutputToContain(substr(hash('sha256', 'wamid.status'), 0, 12))
        ->expectsOutputToContain('menu')
        ->doesntExpectOutputToContain('6280000000001')
        ->doesntExpectOutputToContain('Halo Dominic')
        ->assertSuccessful();
});
