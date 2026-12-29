<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\RoomRate;
use App\Domain\WhatsApp\ChatEngine;
use App\Domain\WhatsApp\ChatState;
use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\ChatbotInventory;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Jakarta'));
    ChatbotInventory::seed();
    Hotel::query()->whereKey(1)->update(['mobile_phone' => '085858778888', 'phone' => '(0281) 6574888']);
    config([
        'whatsapp.enabled' => true,
        'whatsapp.gemini_demo' => true,
        'whatsapp.gemini_key' => 'synthetic-test-key',
        'whatsapp.phone_number_id' => '123456',
        'whatsapp.verify_token' => 'verification-test',
        'whatsapp.app_secret' => 'test-secret',
        'whatsapp.access_token' => 'test-access',
        'whatsapp.graph_version' => 'v25.0',
    ]);
});

function uatPostAndWork(string $id, string $body, string $sender = '6280000000055'): WhatsAppMessage
{
    $raw = json_encode([
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'metadata' => ['phone_number_id' => '123456', 'display_phone_number' => '+1 555-010-0100'],
                    'messages' => [[
                        'from' => $sender, 'id' => $id, 'timestamp' => (string) now()->getTimestamp(),
                        'type' => 'text', 'text' => ['body' => $body],
                    ]],
                ],
            ]],
        ]],
    ], JSON_THROW_ON_ERROR);

    test()->call('POST', '/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, 'test-secret'),
    ], $raw)->assertOk();

    test()->artisan('queue:work', ['connection' => 'whatsapp', '--queue' => 'whatsapp', '--once' => true, '--sleep' => 0])->assertExitCode(0);

    return WhatsAppMessage::query()->where('inbound_id', $id)->sole();
}

function uatBusinessSnapshot(): array
{
    return [
        'bookings' => DB::table('bookings')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        'booking_rooms' => DB::table('booking_rooms')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        'booking_nights' => DB::table('booking_nights')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        'payments' => DB::table('payments')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        'room_rates' => DB::table('room_rates')->orderBy('id')->get(['id', 'room_id', 'date', 'price', 'allotment'])->map(fn ($r) => (array) $r)->all(),
        'extrabed_rates' => DB::table('extrabed_rates')->orderBy('id')->get(['id', 'hotel_id', 'date', 'price', 'allotment'])->map(fn ($r) => (array) $r)->all(),
    ];
}

it('menjaga seluruh tabel bisnis identik sesudah alur lengkap U04 tanpa menerbitkan booking atau invoice (U05)', function (): void {
    Http::fake(['graph.facebook.com/*' => fn (Request $r) => Http::response(['messages' => [['id' => 'out.'.$r['context']['message_id']]]])]);

    $before = uatBusinessSnapshot();

    // Penguji A: pencarian lengkap dengan extra bed -> konfirmasi -> "pesan sekarang" -> pilih 1 -> draf admin.
    uatPostAndWork('wamid.u05.1', '12-14 Desember 2 kamar 4 orang 2 extra bed', '6280000000051');
    $search = uatPostAndWork('wamid.u05.2', 'ya', '6280000000051');
    $askChoice = uatPostAndWork('wamid.u05.3', 'Pesan sekarang', '6280000000051');
    $handoffA = uatPostAndWork('wamid.u05.4', '1', '6280000000051');

    // Penguji B: langsung meminta admin tanpa pencarian.
    $handoffB = uatPostAndWork('wamid.u05.5', 'admin', '6280000000052');

    $after = uatBusinessSnapshot();

    expect($after)->toBe($before)
        ->and($search->reply_text)->toContain('perkiraan subtotal kamar Rp1.500.000', 'perkiraan subtotal extra bed Rp900.000')
        ->and($askChoice->reply_text)->toContain('Balas nomor kamar yang Anda pilih')
        ->and($handoffA->reply_action)->toBe('admin')
        ->and($handoffA->reply_text)->toContain('https://wa.me/6285858778888?text=', 'Deluxe Double', '2 extra bed')
        ->not->toContain('kode booking', 'invoice', 'terkonfirmasi')
        ->and($handoffB->reply_action)->toBe('admin')
        ->and($handoffB->reply_text)->toContain('https://wa.me/6285858778888?text=');
});

it('tidak mengarang harga ketika pembacaan data inventaris terputus (U07)', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'out.never']]])]);

    // Simulasikan koneksi data inventaris terputus saat worker membaca tarif kamar.
    uatPostAndWork('wamid.u07.prep', '12-14 Desember 2 kamar 4 orang', '6280000000053');

    $broken = true;
    DB::beforeExecuting(function (string $query) use (&$broken): void {
        if ($broken && str_contains($query, 'room_rates')) {
            throw new RuntimeException('Simulasi database inventaris terputus');
        }
    });

    try {
        $failed = uatPostAndWork('wamid.u07.fail', 'ya', '6280000000053');
    } finally {
        $broken = false;
    }

    // Karena gagal sebelum menghubungi Meta, pesan tetap pending (bukan uncertain) dan tidak ada balasan harga rekaan terkirim.
    expect($failed)->state->toBe('pending')->reply_text->toBeNull();
    expect(Http::recorded(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com')))->toHaveCount(1);
});

it('tidak mengarang kebijakan untuk topik FAQ yang belum disetujui atau di luar daftar resmi (U08)', function (): void {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
        'candidates' => [[
            'finishReason' => 'STOP',
            'content' => ['parts' => [['functionCall' => ['name' => 'faq', 'args' => ['topic' => 99]]]]],
        ]],
        'usageMetadata' => ['totalTokenCount' => 600],
    ])]);

    $engine = app(ChatEngine::class);
    // 1. Nomor topik di luar daftar resmi dari menu informasi.
    $info = $engine->reply(new ChatState, '1');
    $unknownTopic = $engine->reply($info->state, '99');
    expect($unknownTopic->text)->toContain('Nomor topik itu tidak ada', 'ketik *menu*');

    // 2. Gemini mengusulkan topik FAQ yang tidak ada di CSV resmi -> ditolak sebagai invalid_call, bot menawarkan menu/admin.
    $unapproved = $engine->reply(new ChatState, 'Apakah ada kebijakan khusus acara pernikahan?');
    expect($unapproved->action)->toBe('gemini_invalid_call')
        ->and($unapproved->text)->toContain('Maaf, saya belum bisa menjawab pertanyaan itu sekarang.', '4. Hubungi admin');
});

it('tetap aman saat Gemini 429, timeout dan invalid_call lalu menampilkan tarif Laravel terbaru saat pulih (U10)', function (): void {
    $validAvailability = [
        'candidates' => [[
            'finishReason' => 'STOP',
            'content' => ['parts' => [['functionCall' => [
                'name' => 'availability',
                'args' => ['check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'rooms' => 2, 'guests' => 4],
            ]]]],
        ]],
        'modelVersion' => 'gemini-3.5-flash-lite',
        'usageMetadata' => ['promptTokenCount' => 700, 'candidatesTokenCount' => 20, 'totalTokenCount' => 720],
    ];

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['code' => 429]], 429)
            ->pushFailedConnection('cURL error 28: Operation timed out after 8001 milliseconds')
            ->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['functionCall' => ['name' => 'create_booking', 'args' => []]]]]]]])
            ->push($validAvailability),
    ]);

    $engine = app(ChatEngine::class);
    $r429 = $engine->reply(new ChatState, 'Ada kamar kosong tanggal tersebut?');
    $rTimeout = $engine->reply(new ChatState, 'Ada kamar kosong tanggal tersebut?');
    $rInvalid = $engine->reply(new ChatState, 'Ada kamar kosong tanggal tersebut?');

    expect($r429->action)->toBe('gemini_http_429')
        ->and($rTimeout->action)->toBe('gemini_connection')
        ->and($rInvalid->action)->toBe('gemini_invalid_call');
    foreach ([$r429, $rTimeout, $rInvalid] as $turn) {
        expect($turn->text)->toContain('Maaf, saya belum bisa menjawab pertanyaan itu sekarang.', '4. Hubungi admin')
            ->and($turn->trace['model'])->toBe(GeminiAssistant::MODEL);
    }

    // Ubah tarif fixture kamar 101 (malam 12 Des: 300.000 -> 500.000; total 2 kamar x (500.000 + 450.000) = Rp1.900.000).
    RoomRate::query()->where('room_id', 101)->whereDate('date', '2026-12-12')->update(['price' => 500_000]);

    // Saat Gemini pulih, konfirmasi lalu cari: subtotal harus mengikuti tarif Laravel terbaru, bukan harga lama.
    $recovered = $engine->reply(new ChatState, 'Tolong cekkan kamar dong kak');
    $searched = $engine->reply($recovered->state, 'ya');

    expect($recovered->action)->toBe('gemini_availability')
        ->and($recovered->state->stage)->toBe('confirm')
        ->and($recovered->trace['model'])->toBe(GeminiAssistant::MODEL)
        ->and($searched->action)->toBe('search')
        ->and($searched->text)->toContain('1. Deluxe Double — perkiraan subtotal kamar Rp1.900.000')
        ->not->toContain('Rp1.500.000');

    // Pastikan tidak ada peralihan otomatis ke model lain/berbayar.
    Http::assertSentCount(4);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/models/'.GeminiAssistant::MODEL.':generateContent'));
});
