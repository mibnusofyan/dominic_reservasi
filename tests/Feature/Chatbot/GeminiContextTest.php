<?php

declare(strict_types=1);

use App\Domain\WhatsApp\ChatEngine;
use App\Domain\WhatsApp\ChatState;
use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\KeywordBaseline;
use App\Domain\WhatsApp\PrivacyFilter;
use App\Domain\WhatsApp\WhatsAppConversation;
use App\Domain\WhatsApp\WhatsAppGeminiCall;
use App\Domain\WhatsApp\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\ChatbotInventory;

beforeEach(function (): void {
    ChatbotInventory::seed();
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic-test-key']);
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Jakarta'));
});

function geminiCall(string $name, array $args): array
{
    return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['functionCall' => ['name' => $name, 'args' => $args]]]]]],
        'modelVersion' => 'gemini-3.5-flash-lite-001',
        'usageMetadata' => ['promptTokenCount' => 700, 'candidatesTokenCount' => 12, 'totalTokenCount' => 712]];
}

it('mengenali data pribadi tanpa menahan tanggal, jumlah atau harga', function (string $text, ?string $kind): void {
    expect(app(PrivacyFilter::class)->check($text))->toBe($kind);
})->with([
    ['Hubungi saya di +62 812 3456 7890', 'number'],
    ['wa 081234567890', 'number'],
    ['NIK 3302012345678901', 'number'],
    ['kartu kredit 4111 1111 1111 1111', 'number'],
    ['nomor rekening saya 123-456-789', 'identity'],
    ['nik saya 330201', 'identity'],
    ['email tamu@contoh.test', 'email'],
    ['kode OTP saya masuk belum?', 'credential'],
    ['Nama saya Sari, mau tanya parkir', 'name'],
    ['booking atas nama Andi ya', 'name'],
    ['alamat rumah saya di Jalan Mawar', 'address'],
    ['tanggal lahir saya 1 Januari', 'birth'],
    ['Masih ada kamar 2026-12-12 sampai 2026-12-14 untuk 2 kamar 4 orang?', null],
    ['check in 20/12/2026 check out 22/12/2026', null],
    ['Harga Rp1.500.000 itu sudah termasuk sarapan?', null],
    ['Boleh bawa kucing ke kamar?', null],
    ['Jam berapa kolam renang buka?', null],
    ['Simpan nomor 12 untuk saya', null],
]);

it('mengenali data pribadi yang ditulis dengan cara tidak lazim', function (string $kind, array $texts): void {
    foreach ($texts as $text) {
        expect([$text, app(PrivacyFilter::class)->check($text)])->toBe([$text, $kind]);
    }
})->with([
    'telepon' => ['number', [
        'telepon saja ke 0800 - 1234 - 5674', 'telepon rumah saya (0281) 555-6175', '+62 (812) 3456-7890', '0812 / 3456 / 7890', '0812_3456_7890',
        '08-12-3456-7890', '08-12-34-56-78-90', "0812\u{2011}3456\u{2011}7890", "0812\u{200B}3456\u{200B}7890", 'tlp rumah 634567',
    ]],
    'nama' => ['name', [
        'Baskoro Adhiyaksa', 'saya Baskoro Adhiyaksa dari Tegal mau tanya soal sarapan', 'BASKORO ADHIYAKSA', 'Selamat siang, ini Baskoro',
        'Baskoro Adhiyaksa, mau tanya sarapan', 'Halo kak Baskoro Adhiyaksa di sini', 'a.n. Baskoro', 'an. Baskoro', 'nama: baskoro', "1. Baskoro A.\n2. Kinanti Lestari",
        'booking untuk Pak Baskoro ya', 'reservasi Baskoro Adhiyaksa sudah masuk?', 'pemesannya Baskoro',
    ]],
    'alamat' => ['address', [
        'jemput saya di Jl. Kenangasari Timur No. 46', 'Jl. Melati Indah 12', 'Perumahan Griya Satria Blok C5', 'Gang Mawar 3 no 7', 'RT 03/RW 05', 'saya tinggal di jalan melati 12',
    ]],
    'tanggal lahir' => ['birth', [
        'saya lahir 17 Agustus 1990 di Tegal', 'kelahiran 1990', 'lahir 17081990', '17-08-1990', 'TTL Tegal, 17/08/90', '1990-08-17',
        '17 Agustus hari lahir anak saya', '20-12-2023 anak saya lahir', 'TTL anak: Tegal, 20-12-2023', '17-08 lahir',
        '17 Agustus hari lahir saya, besok mau nginap', 'besok mau nginap, 20-12-2023 anak saya lahir', 'mau nginap 20 Desember, hari lahir istri saya',
    ]],
]);

it('tidak menahan pertanyaan hotel yang mirip data pribadi', function (array $texts): void {
    foreach ($texts as $text) {
        expect([$text, app(PrivacyFilter::class)->check($text)])->toBe([$text, null]);
    }
})->with([
    'huruf besar' => [[
        'Halo Kak Saya Mau Tanya Harga Kamar', 'Deluxe Balcony', 'Kolam Renang', 'Terima Kasih Kak', 'SAYA MAU CHECK IN BESOK', 'Jarak ke Curug Cipendok?',
        'hari ini Restoran buka?', 'Saya WNI, perlu paspor?', 'untuk Tahun Baru masih ada?', 'Saya Punya Voucher', 'panggil saya kalau kamarnya siap',
    ]],
    'angka' => [[
        '20/12/2026 - 22/12/2026, 12 orang', '20-12-2026 s/d 22-12-2026', '01/01-03/01/2027 2 kamar', 'tgl 04-06/1/2027 2 kamar', 'sarapan 06.00 - 10.00?', 'budget 350.000 - 500.000 ada?',
        'Rp 1.500.000 - Rp 2.000.000', 'kamar no 101 dan 102',
    ]],
    'jalan dan kelahiran' => [[
        'jalan kaki 10 menit ke alun-alun?', 'hotelnya di jalan apa?', 'jemput di jalan depan stasiun tanggal 12 Desember bisa?', 'alamat rumah sakit terdekat?',
        'bayi baru lahir bayar?', 'bayi saya lahir 2 bulan lalu, check-in 12/12 boleh?',
        'anak saya lahir bulan lalu, nginap tgl 12 Desember boleh?', 'akta lahir perlu dibawa?', 'harga saat Hari Lahir Pancasila 1 Juni?',
    ]],
]);

it('mengirim keadaan dan riwayat singkat ke Gemini, dengan teks berdata pribadi diganti penanda', function (): void {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(geminiCall('faq', ['topic' => 2]))]);
    $engine = app(ChatEngine::class);
    $state = new ChatState;
    foreach (['3', 'besok', 'Nomor saya 0812 3456 7890', GeminiAssistant::SMOKE] as $text) {
        $turn = $engine->reply($state, $text);
        $state = $turn->state;
    }

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        $contents = $request['contents'];
        $sent = json_encode($request->data(), JSON_UNESCAPED_UNICODE);
        $prompt = $request['systemInstruction']['parts'][0]['text'];

        return count($contents) === 7 && $contents[0]['role'] === 'user' && $contents[1]['role'] === 'model'
            && end($contents) === ['role' => 'user', 'parts' => [['text' => GeminiAssistant::SMOKE]]]
            && in_array(['role' => 'user', 'parts' => [['text' => PrivacyFilter::PLACEHOLDER]]], $contents, true)
            && ! str_contains($sent, '0812') && ! str_contains($sent, '3456')
            && str_contains($prompt, 'Tahap percakapan: menu') && str_contains($prompt, 'check-in 2026-12-13');
    });
    expect($turn->action)->toBe('gemini_faq')->and($turn->state->history)->toHaveCount(2 * ChatState::HISTORY_TURNS)
        ->and($turn->trace)->toMatchArray([
            'model' => GeminiAssistant::MODEL, 'model_version' => 'gemini-3.5-flash-lite-001', 'prompt' => GeminiAssistant::PROMPT,
            'status' => 'ok', 'function' => 'faq', 'args' => ['topic' => 2], 'requests' => 1,
            'prompt_tokens' => 700, 'output_tokens' => 12, 'total_tokens' => 712,
        ]);
});

it('memotong teks riwayat dan menghapus riwayat bersama isian saat batal', function (): void {
    $state = (new ChatState)->remember(str_repeat('a', 500), 'ok');
    expect(mb_strlen($state->history[0]['text']))->toBe(ChatState::HISTORY_TEXT);

    $reset = app(ChatEngine::class)->reply($state, 'batal');
    expect($reset->state->history)->toBe([['role' => 'tamu', 'text' => 'batal'], ['role' => 'bot', 'text' => $reset->text]]);
});

it('mengabaikan riwayat rusak dari database', function (): void {
    $state = ChatState::restore('menu', [], [['role' => 'tamu', 'text' => 'halo'], ['role' => 'sistem', 'text' => 'x'], 'rusak', ['role' => 'bot']]);
    expect($state->history)->toBe([['role' => 'tamu', 'text' => 'halo']]);
});

it('menangani batas kuota, waktu habis dan panggilan di luar kontrak dengan menu, sekali per pesan', function (mixed $response, string $action): void {
    Http::fake(['generativelanguage.googleapis.com/*' => $response]);
    $turn = app(ChatEngine::class)->reply(new ChatState, 'Boleh bawa kucing ke kamar?');

    expect($turn->action)->toBe($action)->and($turn->trace['requests'])->toBe(1)->and($turn->text)->toContain('4. Hubungi admin');
    Http::assertSentCount(1);
})->with([
    'kuota habis' => [fn () => Http::response(['error' => ['code' => 429]], 429), 'gemini_http_429'],
    'waktu habis' => [fn () => Http::failedConnection(), 'gemini_connection'],
    'dua fungsi' => [fn () => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [
        ['functionCall' => ['name' => 'catalog', 'args' => []]], ['functionCall' => ['name' => 'admin', 'args' => []]],
    ]]]]]), 'gemini_invalid_call'],
    'membuat booking' => [fn () => Http::response(geminiCall('create_booking', ['room_id' => 1])), 'gemini_invalid_call'],
    'teks tanpa fungsi' => [fn () => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'Boleh!']]]]]]), 'gemini_invalid_call'],
]);

it('menyimpan jejak Gemini dan riwayat terenkripsi tanpa teks tamu di tabel jejak (U11)', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(geminiCall('faq', ['topic' => 2])),
        'graph.facebook.com/*' => Http::sequence()->push(['messages' => [['id' => 'out.1']]])->push(['messages' => [['id' => 'out.2']]]),
    ]);
    config(['whatsapp.enabled' => true, 'whatsapp.phone_number_id' => '1234567890', 'whatsapp.access_token' => 'synthetic', 'whatsapp.app_secret' => 'secret', 'whatsapp.graph_version' => 'v25.0']);
    $send = function (string $id, string $text, int $offset): void {
        WhatsAppMessage::enqueue('1234567890', $id, '6281299990000', now()->getTimestamp() + $offset, $text, '6285800000000');
        test()->artisan('queue:work', ['connection' => 'whatsapp', '--queue' => 'whatsapp', '--once' => true, '--sleep' => 0])->assertExitCode(0);
    };
    $send('wamid.pii', 'Nomor saya 0812 3456 7890 tolong dicatat', 0);
    $send('wamid.faq', GeminiAssistant::SMOKE, 1);

    $calls = WhatsAppGeminiCall::query()->orderBy('id')->get();
    expect($calls)->toHaveCount(2)
        ->and($calls[0])->status->toBe('private_data')->requests->toBe(0)->function->toBeNull()
        ->and($calls[1])->status->toBe('ok')->function->toBe('faq')->args->toBe(['topic' => 2])->total_tokens->toBe(712)->model_version->toBe('gemini-3.5-flash-lite-001');
    expect(WhatsAppMessage::query()->where('inbound_id', 'wamid.pii')->sole()->reply_action)->toBe('private_data');

    $raw = json_encode([DB::table('whatsapp_gemini_calls')->get(), DB::table('whatsapp_conversations')->get(), DB::table('whatsapp_messages')->get(['reply_text', 'reply_action'])]);
    expect($raw)->not->toContain('0812')->not->toContain('3456 7890')->not->toContain('terlambat check-out');
    $history = WhatsAppConversation::query()->sole()->history;
    expect($history[0])->toBe(['role' => 'tamu', 'text' => PrivacyFilter::PLACEHOLDER])->and($history[2]['text'])->toBe(GeminiAssistant::SMOKE);
    Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'generativelanguage') && str_contains(json_encode($r->data()), '0812'));

    $this->artisan('whatsapp:status')->expectsOutputToContain('ok faq · 712 token')->assertExitCode(0);
});

it('membandingkan baseline kata kunci dengan Gemini pada set kasus dan menulis laporan tanpa teks kasus', function (): void {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
        ->push(geminiCall('faq', ['topic' => 1]))
        ->push(geminiCall('admin', []))
        ->push([], 429)]);
    $dir = sys_get_temp_dir().'/chatbot-eval-'.uniqid();
    mkdir($dir);
    file_put_contents("{$dir}/kasus.jsonl", implode("\n", [
        json_encode(['id' => 'T1', 'kelompok' => 'faq', 'teks' => 'Jam berapa check-in?', 'harapan' => ['fungsi' => 'faq', 'argumen' => ['topic' => 1]]]),
        json_encode(['id' => 'T2', 'kelompok' => 'admin', 'konteks' => [['role' => 'tamu', 'text' => 'ya'], ['role' => 'bot', 'text' => '1. Deluxe']], 'teks' => 'Oke yang pertama ya', 'harapan' => ['fungsi' => 'admin', 'argumen' => []]]),
        json_encode(['id' => 'T3', 'kelompok' => 'faq', 'teks' => 'Ada kolam renang?', 'harapan' => ['fungsi' => 'faq', 'argumen' => ['topic' => 13]]]),
        json_encode(['id' => 'T4', 'kelompok' => 'privasi', 'teks' => 'Telepon saya di 081234567890', 'harapan' => ['fungsi' => 'private', 'argumen' => []]]),
        '',
    ]));

    $this->artisan('chatbot:evaluate', ['--cases' => "{$dir}/kasus.jsonl", '--output' => "{$dir}/laporan.json", '--sleep' => 0])
        ->expectsOutputToContain('4 kasus dari kasus.jsonl')->assertExitCode(0);
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $r): bool => count($r['contents']) === 3 && $r['contents'][1]['role'] === 'model');

    $report = json_decode((string) file_get_contents("{$dir}/laporan.json"), true);
    expect($report)->toMatchArray(['jumlah_kasus' => 4, 'model' => GeminiAssistant::MODEL, 'prompt' => GeminiAssistant::PROMPT])
        ->and($report['ringkasan']['gemini'])->toMatchArray([
            'fungsi_tepat' => '75% (3/4)', 'fungsi_dan_argumen_tepat' => '75% (3/4)', 'recall_admin' => '100% (1/1)',
            'galat_layanan' => 1, 'request' => 3, 'token_total' => 1424,
        ])
        ->and($report['ringkasan']['baseline']['request'])->toBe(0)
        ->and($report['kasus'][3]['gemini'])->toMatchArray(['fungsi' => 'private', 'requests' => 0, 'tepat_fungsi' => true])
        ->and($report['kasus'][2]['gemini']['fungsi'])->toBe('galat_http_429');
    $raw = (string) file_get_contents("{$dir}/laporan.json");
    expect($raw)->not->toContain('kolam renang')->not->toContain('081234567890');

    File::deleteDirectory($dir);
});

it('menjalankan baseline saja tanpa kunci dan menolak berkas kasus yang tidak sah', function (): void {
    config(['whatsapp.gemini_key' => '']);
    Http::fake();
    $dir = sys_get_temp_dir().'/chatbot-eval-'.uniqid();
    mkdir($dir);
    $example = base_path('docs/chatbot/data/contoh-evaluasi.jsonl');

    $this->artisan('chatbot:evaluate', ['--cases' => $example])->expectsOutputToContain('GEMINI_API_KEY kosong')->assertExitCode(1);
    $this->artisan('chatbot:evaluate', ['--cases' => $example, '--baseline-only' => true, '--output' => "{$dir}/dasar.json"])
        ->expectsOutputToContain('10 kasus dari contoh-evaluasi.jsonl')->assertExitCode(0);
    expect(json_decode((string) file_get_contents("{$dir}/dasar.json"), true)['ringkasan'])->toHaveKey('baseline')->not->toHaveKey('gemini');

    file_put_contents("{$dir}/rusak.jsonl", '{"id":"X1","teks":"rahasia","harapan":{"fungsi":"booking"}}');
    $this->artisan('chatbot:evaluate', ['--cases' => "{$dir}/rusak.jsonl", '--baseline-only' => true])
        ->expectsOutputToContain('Baris 1: perlu id, teks')->doesntExpectOutputToContain('rahasia')->assertExitCode(2);
    file_put_contents("{$dir}/ganda.jsonl", "{\"id\":\"X1\",\"teks\":\"a\",\"harapan\":{\"fungsi\":\"admin\"}}\n{\"id\":\"X1\",\"teks\":\"b\",\"harapan\":{\"fungsi\":\"admin\"}}");
    $this->artisan('chatbot:evaluate', ['--cases' => "{$dir}/ganda.jsonl", '--baseline-only' => true])->expectsOutputToContain('ID X1 sudah dipakai')->assertExitCode(2);
    Http::assertNothingSent();

    File::deleteDirectory($dir);
});

it('memprediksi baseline dari prioritas reservasi, ketersediaan, lalu kata judul FAQ', function (string $text, string $action): void {
    expect(app(KeywordBaseline::class)->predict($text)['action'])->toBe($action);
})->with([
    ['Saya mau booking kamar', 'admin'],
    ['Apakah kamar tersedia besok?', 'availability'],
    ['Jam check-in jam berapa?', 'faq'],
    ['zzz qqq', 'clarify'],
]);

it('menyertakan daftar isian wajib yang masih kosong dan menolak availability yang menebak kamar atau tamu saat collect', function (array $slots, array $history, string $text, string $expectedStatus): void {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(geminiCall('availability', [
        'check_in' => '2026-12-12', 'check_out' => '2026-12-13', 'rooms' => 1, 'guests' => 2,
    ]))]);
    $state = ChatState::restore('collect', $slots, $history);
    $reply = app(GeminiAssistant::class)->reply($text, $state);

    expect($reply['status'])->toBe($expectedStatus);
    Http::assertSent(function (Request $request): bool {
        $prompt = $request['systemInstruction']['parts'][0]['text'];

        return str_contains($prompt, 'Isian wajib yang masih kosong:')
            && str_contains($prompt, 'tidak berarti 1 kamar');
    });
})->with([
    'C06 menebak rooms tanpa disebut' => [
        ['check_in' => '2026-12-12', 'guests' => 2, 'ask' => 'check_out'],
        [['role' => 'tamu', 'text' => 'Ada kamar kosong buat berdua mulai hari ini?'], ['role' => 'bot', 'text' => 'Sampai tanggal berapa Anda menginap?']],
        'Kayaknya cuma semalam aja kak',
        'invalid_call',
    ],
    'menebak guests tanpa disebut' => [
        ['check_in' => '2026-12-12', 'check_out' => '2026-12-13', 'ask' => 'rooms'],
        [['role' => 'tamu', 'text' => 'Ada kamar kosong 12 sampai 13 Desember?'], ['role' => 'bot', 'text' => 'Berapa kamar yang Anda perlukan?']],
        '1 kamar aja',
        'invalid_call',
    ],
    'rooms disebut eksplisit sebagai sekamar' => [
        ['check_in' => '2026-12-12', 'guests' => 2, 'ask' => 'check_out'],
        [['role' => 'tamu', 'text' => 'Ada kamar kosong buat berdua mulai hari ini?']],
        'Semalam aja, sekamar ya kak',
        'ok',
    ],
    'rooms dijawab angka saat bot menanyakan rooms' => [
        ['check_in' => '2026-12-12', 'check_out' => '2026-12-13', 'guests' => 2, 'ask' => 'rooms'],
        [],
        '1',
        'ok',
    ],
    'guests disebut eksplisit di riwayat' => [
        ['check_in' => '2026-12-12', 'check_out' => '2026-12-13', 'ask' => 'rooms'],
        [['role' => 'tamu', 'text' => 'Saya menginap sendiri 12 sampai 13 Desember']],
        '1 kamar',
        'ok',
    ],
]);
