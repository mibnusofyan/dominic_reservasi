<?php

declare(strict_types=1);

use App\Domain\Catalog\Facility;
use App\Domain\Hotel\Hotel;
use App\Domain\WhatsApp\ChatEngine;
use App\Domain\WhatsApp\ChatParser;
use App\Domain\WhatsApp\ChatState;
use App\Domain\WhatsApp\ChatTurn;
use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\PrivacyFilter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\ChatbotInventory;

beforeEach(function (): void {
    ChatbotInventory::seed();
    // Nomor dan email internal sengaja diisi supaya tes bisa memastikan keduanya tidak pernah tampil.
    Hotel::query()->whereKey(1)->update([
        'mobile_phone' => '0858 5877 8888', 'phone' => '(0281) 6574888', 'email' => 'info@dominic.test',
        'staff_whatsapp_number' => '0811 2222 3333', 'reservation_email' => 'internal@dominic.test',
    ]);
    // Sabtu, 12 Desember 2026: malam pertama fixture inventaris.
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Jakarta'));
});

/**
 * Mengirim pesan berurutan ke mesin percakapan dan mengembalikan setiap giliran.
 *
 * @param  list<string>  $messages
 * @return list<ChatTurn>
 */
function chatTurns(array $messages, ?ChatState $state = null, ?string $botPhone = null): array
{
    $turns = [];
    $state ??= new ChatState;
    foreach ($messages as $message) {
        $turns[] = $turn = app(ChatEngine::class)->reply($state, $message, $botPhone);
        $state = $turn->state;
    }

    return $turns;
}

function adminDraft(string $details = '', string $choice = ''): string
{
    return 'Halo Admin Dominic Hotel Purwokerto, saya ingin menanyakan reservasi'.$details.$choice;
}

it('menampilkan menu empat pilihan untuk sapaan, perintah menu dan pesan kosong', function (string $text): void {
    [$turn] = chatTurns([$text]);

    expect($turn->action)->toBe('menu')->and($turn->state->stage)->toBe('menu')
        ->and($turn->text)->toContain('Dominic Hotel Purwokerto', '1. Informasi hotel', '2. Pilihan kamar', '3. Cek harga dan ketersediaan', '4. Hubungi admin');
})->with(['Halo', 'menu', 'Selamat pagi kak', '', 'Halo, saya penguji']);

it('menjawab topik FAQ resmi dari menu informasi', function (): void {
    [$info, $answer, $missing, $back] = chatTurns(['1', '2', '99', 'menu']);

    expect($info->state->stage)->toBe('info')
        ->and($info->text)->toContain('1. Jam check-in dan check-out', '23. Jam layanan resepsionis dan WhatsApp staf')
        ->and($answer->action)->toBe('faq')->and($answer->text)->toContain('18.00 WIB')
        ->and($missing->text)->toContain('Nomor topik itu tidak ada')
        ->and($back->state->stage)->toBe('menu');
});

it('menampilkan alamat, peta dan fasilitas Dominic di menu informasi', function (): void {
    Hotel::query()->whereKey(1)->update(['address' => 'Jl. Uji Sintetis No. 1, Purwokerto', 'maps_url' => 'https://maps.example.test/dominic']);
    Facility::query()->create(['hotel_id' => 1, 'name' => 'Lobi DM']);
    Facility::query()->create(['hotel_id' => 2, 'name' => 'Lobi COR']);
    [$info] = chatTurns(['informasi']);

    expect($info->action)->toBe('info')
        ->and($info->text)->toContain("Dominic Hotel Purwokerto\nAlamat: Jl. Uji Sintetis No. 1, Purwokerto\nPeta: https://maps.example.test/dominic\nFasilitas: Lobi DM.")
        ->and($info->text)->not->toContain('Lobi COR');
});

it('hanya menampilkan kamar Dominic dan membaca detail dari nomor pilihan', function (): void {
    [$list, $missing] = chatTurns(['kamar', '9']);
    $number = array_search(101, $list->state->options(), true) + 1;
    [$detail] = chatTurns([(string) $number], $list->state);

    // Hotel 2 juga punya "Deluxe Double"; daftar hanya memuat kamar hotel 1.
    expect($list->state->options())->toEqualCanonicalizing([101, 102, 103, 104])
        ->and(substr_count($list->text, 'Deluxe Double'))->toBe(1)->and($list->text)->not->toContain('Family')
        ->and($missing->text)->toContain('Nomor kamar itu tidak ada')
        ->and($detail->action)->toBe('room')->and($detail->state->stage)->toBe('menu')
        ->and($detail->text)->toContain('Deluxe Double', 'Untuk 2 orang, ranjang double', 'Bisa ditambah extra bed', '*3* untuk cek harga');
});

it('mengumpulkan isian lintas pesan, mengonfirmasi, mencari, lalu menyiapkan draf ke admin', function (): void {
    [$ask, $fixed, $out, $confirm, $results, $handoff] = chatTurns([
        'Ada kamar untuk 4 orang besok?', 'maaf, check-in 12 Desember', 'sampai 14 desember', '2', 'ya', '1',
    ]);

    expect($ask->text)->toContain('Tercatat: check-in Minggu, 13 Desember 2026; 4 tamu.', 'Sampai tanggal berapa')
        ->and($ask->state->slots)->toMatchArray(['check_in' => '2026-12-13', 'guests' => 4, 'ask' => 'check_out'])
        ->and($fixed->state->slots)->toMatchArray(['check_in' => '2026-12-12', 'ask' => 'check_out'])
        ->and($out->text)->toContain('Berapa kamar')
        ->and($confirm->state->stage)->toBe('confirm')
        ->and($confirm->text)->toContain('Check-in: Sabtu, 12 Desember 2026', 'Check-out: Senin, 14 Desember 2026 (2 malam)', '2 kamar untuk 4 tamu', '*ya*');

    // Keempat status domain tampil, varian yang tersedia lebih dulu.
    expect($results->action)->toBe('search')->and($results->state->options())->toBe([101, 103])
        ->and($results->text)->toContain(
            '1. Deluxe Double — perkiraan subtotal kamar Rp1.500.000',
            '2. Studio — tarif untuk tanggal ini perlu dikonfirmasi admin',
            '• Superior Twin — jatah daring belum cukup',
            '• Kamar Solo — kapasitas belum cukup untuk 4 tamu dalam 2 kamar',
            'dapat berubah sampai dikonfirmasi admin',
        )
        ->and(strpos($results->text, 'Deluxe Double'))->toBeLessThan(strpos($results->text, 'Superior Twin'));

    $draft = adminDraft(' untuk 12–14 Desember 2026, 2 kamar, 4 tamu.', ' Pilihan saya Deluxe Double. Mohon cek kembali ketersediaan dan harga akhirnya.');
    expect($handoff->action)->toBe('admin')->and($handoff->state->stage)->toBe('menu')
        ->and($handoff->state->slots)->toMatchArray(['choice_id' => 101, 'choice_name' => 'Deluxe Double'])
        ->and($handoff->text)->toContain('Pilihan Anda: Deluxe Double.', 'https://wa.me/6285858778888?text='.rawurlencode($draft), 'Ringkasan: '.$draft)
        ->and($handoff->text)->toContain('WhatsApp staf hotel aktif setiap hari pukul 08.00–22.00 WIB')
        ->and($handoff->text)->not->toContain('6281122223333')->not->toContain('0811 2222 3333')->not->toContain('internal@dominic.test');
});

it('memakai perubahan terakhir untuk pencarian berikutnya', function (): void {
    $turns = chatTurns(['12-14 Desember 2 kamar 4 orang', 'ya', '1', 'jadi 1 kamar 2 tamu', 'ya']);
    [, $first, , $changed, $second] = $turns;

    expect($first->text)->toContain('Rp1.500.000')
        ->and($changed->state->stage)->toBe('confirm')->and($changed->state->slots)->not->toHaveKeys(['choice_id', 'choice_name', 'options'])
        ->and($changed->text)->toContain('1 kamar untuk 2 tamu')
        ->and($second->text)->toContain('1. Deluxe Double — perkiraan subtotal kamar Rp750.000')->not->toContain('Rp1.500.000');
});

it('menggeser masa inap dengan jumlah malam yang sama bila tamu hanya menyebut tanggal baru', function (): void {
    [, $moved] = chatTurns(['12-14 Desember 1 kamar 2 orang', 'geser ke 13 desember']);

    expect($moved->state->slots)->toMatchArray(['check_in' => '2026-12-13', 'check_out' => '2026-12-15'])
        ->and($moved->text)->toContain('Check-in: Minggu, 13 Desember 2026', 'Check-out: Selasa, 15 Desember 2026 (2 malam)');
});

it('menerima jawaban singkat untuk isian yang sedang ditanyakan', function (): void {
    $turns = chatTurns(['3', 'tanggal 14', '16', 'dua', 'tiga']);

    expect(array_map(fn (ChatTurn $turn): ?string => $turn->state->text('ask'), $turns))->toBe(['check_in', 'check_out', 'rooms', 'guests', null])
        ->and($turns[4]->state->slots)->toMatchArray(['check_in' => '2026-12-14', 'check_out' => '2026-12-16', 'rooms' => 2, 'guests' => 3])
        ->and($turns[4]->state->stage)->toBe('confirm');
});

it('membaca nama hari di depan tanggal sebagai satu tanggal', function (string $text, array $slots): void {
    [$turn] = chatTurns([$text]);

    expect($turn->state->slots)->toEqual($slots);
})->with([
    ['check-in Jumat 18 Desember 2 malam', ['check_in' => '2026-12-18', 'check_out' => '2026-12-20', 'ask' => 'rooms']],
    ['Jumat 18 Desember 2 malam', ['check_in' => '2026-12-18', 'check_out' => '2026-12-20', 'ask' => 'rooms']],
    ['Jumat tanggal 18 2 malam', ['check_in' => '2026-12-18', 'check_out' => '2026-12-20', 'ask' => 'rooms']],
    ['nginap hari Sabtu tanggal 19 Desember', ['check_in' => '2026-12-19', 'ask' => 'check_out']],
    ['Jumat 25 Desember sampai Minggu 27 Desember', ['check_in' => '2026-12-25', 'check_out' => '2026-12-27', 'ask' => 'rooms']],
    ['Jumat 25 sampai Minggu 27 Desember', ['check_in' => '2026-12-25', 'check_out' => '2026-12-27', 'ask' => 'rooms']],
    // Bulan yang ditulis sekali di belakang milik tanggal terakhir.
    ['Kamis 31 sampai Sabtu 2 Januari', ['check_in' => '2026-12-31', 'check_out' => '2027-01-02', 'ask' => 'rooms']],
    ['Kamis 31 sampai hari Sabtu 2 Januari 2027', ['check_in' => '2026-12-31', 'check_out' => '2027-01-02', 'ask' => 'rooms']],
    ['Minggu 28 sampai Senin 1 Maret', ['check_in' => '2027-02-28', 'check_out' => '2027-03-01', 'ask' => 'rooms']],
    ['kamar 2 sampai Minggu 20 Desember', ['check_out' => '2026-12-20', 'ask' => 'check_in']],
    // 18 Desember 2026 adalah hari Jumat; tanggalnya yang dipakai.
    ['check-in Senin 18 Desember 2 malam', ['check_in' => '2026-12-18', 'check_out' => '2026-12-20', 'ask' => 'rooms']],
]);

it('tetap membaca nama hari dan tanggal yang disebut sendiri-sendiri', function (string $text, array $slots): void {
    [$turn] = chatTurns([$text]);

    expect($turn->state->slots)->toEqual($slots);
})->with([
    ['check-in Jumat, 18 Desember 2026 check-out Minggu, 20 Desember 2026', ['check_in' => '2026-12-18', 'check_out' => '2026-12-20', 'ask' => 'rooms']],
    ['Jumat sampai Minggu', ['check_in' => '2026-12-18', 'check_out' => '2026-12-20', 'ask' => 'rooms']],
    ['18 Desember sampai Minggu 2 kamar', ['check_in' => '2026-12-18', 'check_out' => '2026-12-20', 'rooms' => 2, 'ask' => 'guests']],
    ['Senin 2 malam 1 kamar', ['check_in' => '2026-12-14', 'check_out' => '2026-12-16', 'rooms' => 1, 'ask' => 'guests']],
    ['hari ini sampai besok', ['check_in' => '2026-12-12', 'check_out' => '2026-12-13', 'ask' => 'rooms']],
    ['nginap 2 minggu 18 Desember', ['check_in' => '2026-12-18', 'ask' => 'check_out']],
    ['2 minggu', []],
]);

it('memakai kedua tanggal bila tamu mengirim rentang saat bot menanyakan check-out', function (string $text): void {
    [, $turn] = chatTurns(['besok', $text]);

    expect($turn->state->slots)->toEqual(['check_in' => '2026-12-18', 'check_out' => '2026-12-20', 'ask' => 'rooms']);
})->with(['Jumat 18 Desember sampai Minggu 20 Desember', '18 Desember sampai 20 Desember']);

it('mengabaikan tanggal lain yang disebut di samping tanggal yang ditanyakan', function (string $question, string $text, array $slots): void {
    [, $turn] = chatTurns([$question, $text]);

    expect($turn->state->slots)->toEqual($slots);
})->with([
    ['besok', 'check-out 20 Desember, karena 21 Desember ada acara', ['check_in' => '2026-12-13', 'check_out' => '2026-12-20', 'ask' => 'rooms']],
    ['besok', 'check-out Minggu 20 Desember, karena Senin 21 Desember ada acara', ['check_in' => '2026-12-13', 'check_out' => '2026-12-20', 'ask' => 'rooms']],
    ['3', 'check-in 18 Desember, karena 19 Desember ada acara', ['check_in' => '2026-12-18', 'ask' => 'check_out']],
    ['3', 'check-in Jumat 18 Desember, karena Sabtu 19 Desember ada acara', ['check_in' => '2026-12-18', 'ask' => 'check_out']],
]);

it('menolak tanggal yang sudah lewat, tidak ada di kalender, atau check-out sebelum check-in', function (string $text, string $note, array $slots): void {
    [$turn] = chatTurns([$text]);

    expect($turn->text)->toContain($note)->and($turn->state->stage)->toBe('collect');
    foreach ($slots as $key => $value) {
        expect($turn->state->slots[$key] ?? null)->toBe($value);
    }
})->with([
    'lewat' => ['check-in 11 Desember', 'Tanggal check-in Jumat, 11 Desember 2026 sudah lewat. Pilih tanggal mulai hari ini, Sabtu, 12 Desember 2026.', ['check_in' => null]],
    'kalender' => ['31 November', 'Tanggal check-in itu tidak ada di kalender.', ['check_in' => null]],
    'terbalik' => ['12 Desember sampai 12 Desember', 'Tanggal check-out harus sesudah check-in, Sabtu, 12 Desember 2026.', ['check_in' => '2026-12-12', 'check_out' => null]],
    'nol' => ['0 kamar', 'Jumlah kamar dan tamu paling sedikit 1.', ['rooms' => null]],
    'lahir tanpa keterangan' => ['17-08-1990', 'Tanggal check-in itu sudah lewat. Pilih tanggal mulai hari ini, Sabtu, 12 Desember 2026.', ['check_in' => null]],
    'tahun dua angka' => ['17/8/90 2 malam', 'Tanggal check-in itu sudah lewat.', ['check_in' => null, 'check_out' => null]],
    'check-in lewat di pesan yang menyebut kelahiran' => ['saya lahir 17-08-1990, check-in 20 Desember 2025', 'Tanggal check-in Sabtu, 20 Desember 2025 sudah lewat.', ['check_in' => null]],
    'check-out lama' => ['check-out 17 Agustus 1990', 'Tanggal check-out itu sudah lewat.', ['check_in' => null, 'check_out' => null]],
]);

it('tidak membaca atau mengulang tanggal lahir sebagai tanggal menginap', function (string $text): void {
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic']);
    Http::fake();
    [$turn] = chatTurns([$text]);

    expect($turn->action)->toBe('private_data')->and($turn->state->slots)->not->toHaveKeys(['check_in', 'check_out'])
        ->and($turn->text)->not->toContain('1990')->not->toContain('Agustus')
        ->and($turn->state->history[0]['text'])->toBe(PrivacyFilter::PLACEHOLDER)
        ->and(app(PrivacyFilter::class)->check($text))->toBe('birth');
    Http::assertNothingSent();
})->with([
    'tanggal lahir saya 17-08-1990', 'saya lahir 17 Agustus 1990 di Tegal', 'TTL: Tegal, 17/8/1990', '17 Agustus 1990 tanggal lahir saya',
    'tgl lahir istri 17 Agustus', 'lahir di Tegal tanggal 17', '17 Agustus tanggal lahir saya', 'tanggal 17 Agustus itu hari lahir anak saya',
    'tanggal lahir - 17 Agustus', 'TTL - 17-08-1990', 'saya lahir Jumat 17 Agustus 1990', 'Jumat 17 Agustus tanggal lahir saya',
]);

it('tetap membaca tanggal menginap di pesan yang juga menyebut kelahiran', function (string $text, string $checkOut): void {
    [$turn] = chatTurns([$text]);

    expect($turn->state->slots)->toMatchArray(['check_in' => '2026-12-20', 'check_out' => $checkOut])->and($turn->text)->not->toContain('1990');
})->with([
    ['saya lahir 17-08-1990, mau nginap 20 Desember 2 malam', '2026-12-22'],
    ['bayi saya baru lahir, 20 Desember 1 malam', '2026-12-21'],
    ['anak saya lahir bulan lalu, nginap 20 Desember 1 malam', '2026-12-21'],
    ['anak saya lahir bulan lalu, check-in 20 Desember check-out 21 Desember', '2026-12-21'],
    ['20 Desember, tanggal lahir saya 17 Agustus 1990, 2 malam', '2026-12-22'],
    ['mau nginap 20 Desember, hari lahir istri saya, 1 malam', '2026-12-21'],
    ['mau nginap Minggu 20 Desember, hari lahir istri saya, 1 malam', '2026-12-21'],
    ['20 Desember, tanggal lahir saya Jumat 17 Agustus 1990, 2 malam', '2026-12-22'],
]);

it('meneruskan permintaan di atas batas pencarian daring ke admin', function (string $text, string $details): void {
    [$turn] = chatTurns([$text]);

    expect($turn->action)->toBe('admin')
        ->and($turn->text)->toContain('paling lama 7 malam, 5 kamar, 10 tamu dan 5 extra bed', rawurlencode(adminDraft($details)));
})->with([
    'malam' => ['12-20 Desember 2 kamar 2 orang', ' untuk 12–20 Desember 2026, 2 kamar, 2 tamu.'],
    'kamar' => ['6 kamar', ' untuk 6 kamar.'],
    'tamu' => ['rombongan 11 orang', ' untuk 11 tamu.'],
    'extra bed' => ['6 extra bed', ' untuk 6 extra bed.'],
]);

it('menawarkan admin dari tahap mana pun dengan draf dari isian yang sudah ada', function (): void {
    [$direct] = chatTurns(['hubungi admin']);
    [, , $midway] = chatTurns(['3', 'besok', 'admin']);
    [, $fromMenu] = chatTurns(['menu', '4']);
    [$booking] = chatTurns(['saya mau booking']);

    expect($direct->action)->toBe('admin')->and($direct->text)->toContain('Ringkasan: '.adminDraft('.', ' Mohon bantuannya.'))
        ->and($midway->text)->toContain('Ringkasan: '.adminDraft(' untuk check-in 13 Desember 2026.', ' Mohon bantuannya.'))
        ->and($midway->state->stage)->toBe('menu')->and($midway->state->slots)->toMatchArray(['check_in' => '2026-12-13'])
        ->and($fromMenu->action)->toBe('admin')
        ->and($booking->action)->toBe('admin');
});

it('meminta nomor pilihan bila tamu ingin memesan dari beberapa hasil', function (): void {
    [, $results, $book, $chosen] = chatTurns(['12-14 Desember 2 kamar 4 orang', 'ya', 'saya ambil kamarnya', 'pilih 2']);

    expect($results->state->options())->toHaveCount(2)
        ->and($book->action)->toBe('results')->and($book->text)->toContain('Balas nomor kamar')
        ->and($chosen->action)->toBe('admin')->and($chosen->text)->toContain('Pilihan Anda: Studio.');
});

it('memakai telepon dan email publik bila nomor admin sama dengan bot atau kosong', function (): void {
    [$circular] = chatTurns(['admin'], botPhone: '6285858778888');
    Hotel::query()->whereKey(1)->update(['mobile_phone' => null]);
    [$empty] = chatTurns(['admin']);
    Hotel::query()->whereKey(1)->update(['phone' => null, 'email' => null]);
    [$none] = chatTurns(['admin']);

    expect($circular->text)->not->toContain('wa.me')->toContain('melalui telepon (0281) 6574888 atau email info@dominic.test')
        ->and($empty->text)->not->toContain('wa.me')->toContain('melalui telepon (0281) 6574888')
        ->and($none->text)->toContain('Silakan hubungi resepsionis Dominic Hotel Purwokerto secara langsung');
    foreach ([$circular, $empty, $none] as $turn) {
        expect($turn->text)->not->toContain('0811 2222 3333')->not->toContain('6281122223333')->not->toContain('internal@dominic.test');
    }
});

it('menghapus isian dengan perintah batal', function (): void {
    [, , $reset] = chatTurns(['3', 'besok', 'batal']);

    expect($reset->action)->toBe('reset')->and($reset->state->slots)->toBe([])->and($reset->text)->toContain('Isian pencarian sudah dihapus.');
});

it('menawarkan menu untuk pesan yang tidak dikenali tanpa memanggil Gemini bila mode demo nonaktif', function (): void {
    config(['whatsapp.gemini_demo' => false, 'whatsapp.gemini_key' => 'synthetic']);
    Http::fake();
    [$turn] = chatTurns(['Apakah boleh membawa kucing ke kamar?']);

    expect($turn->action)->toBe('fallback')->and($turn->trace)->toBeNull()->and($turn->text)->toContain('Maaf, saya belum memahami pesan itu.', '4. Hubungi admin');
    Http::assertNothingSent();
});

it('mengarahkan pesan berdata pribadi ke admin tanpa memanggil Gemini', function (string $text): void {
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic']);
    Http::fake();
    [$turn] = chatTurns([$text]);

    expect($turn->action)->toBe('private_data')->and($turn->trace)->toMatchArray(['status' => 'private_data', 'requests' => 0])
        ->and($turn->text)->toContain('data pribadi', 'https://wa.me/6285858778888?text=')
        ->and($turn->state->history[0])->toBe(['role' => 'tamu', 'text' => PrivacyFilter::PLACEHOLDER]);
    Http::assertNothingSent();
})->with([
    'telepon' => 'Tolong telepon balik ke 0812-3456-7890 ya',
    'NIK' => 'NIK saya 3302012345678901 untuk check-in nanti',
    'email' => 'Kirim invoice ke tamu.sintetis@example.com',
    'nama' => 'Nama saya Budi Sintetis, apakah bisa early check-in?',
    'nama tanpa kata pengantar' => 'Budi Sintetis',
    'telepon berpemisah spasi dan tanda hubung' => 'Telepon saja ke 0812 - 3456 - 7890',
    'alamat tanpa kata alamat' => 'Jemput saya di Jl. Mawar Indah No. 46',
]);

it('menjalankan usulan fungsi Gemini untuk contoh sintetis melalui mesin percakapan', function (array $call, string $action, string $stage, string $text): void {
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic']);
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [[
        'finishReason' => 'STOP', 'content' => ['parts' => [['functionCall' => $call]]],
    ]]])]);
    [$turn] = chatTurns([GeminiAssistant::SMOKE]);

    expect($turn->action)->toBe($action)->and($turn->state->stage)->toBe($stage)->and($turn->text)->toContain($text);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['contents'][0]['parts'][0]['text'] === GeminiAssistant::SMOKE);
})->with([
    'faq' => [['name' => 'faq', 'args' => ['topic' => 2]], 'gemini_faq', 'menu', '18.00 WIB'],
    'admin' => [['name' => 'admin', 'args' => []], 'admin', 'menu', 'https://wa.me/6285858778888?text='],
    'ketersediaan' => [['name' => 'availability', 'args' => ['check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'rooms' => 2, 'guests' => 4]], 'gemini_availability', 'confirm', '2 kamar untuk 4 tamu'],
    'ketersediaan dengan extra bed' => [['name' => 'availability', 'args' => ['check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'rooms' => 2, 'guests' => 4, 'extra_beds' => 2]], 'gemini_availability', 'confirm', '• 2 extra bed'],
    'klarifikasi' => [['name' => 'clarify', 'args' => ['field' => 'check_in']], 'gemini_clarify', 'collect', 'Tanggal berapa Anda ingin check-in?'],
]);

it('menawarkan menu bila Gemini gagal dan mencatat penyebabnya', function (): void {
    config(['whatsapp.gemini_demo' => true, 'whatsapp.gemini_key' => 'synthetic']);
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 429)]);
    [$turn] = chatTurns([GeminiAssistant::SMOKE]);

    expect($turn->action)->toBe('gemini_http_429')->and($turn->text)->toContain('Maaf, saya belum bisa menjawab pertanyaan itu sekarang.', '4. Hubungi admin');
});

it('membaca tanggal, malam, kamar dan tamu dari pesan berbahasa Indonesia', function (string $text, array $dates, ?int $nights, ?int $rooms, ?int $guests): void {
    $parser = app(ChatParser::class);
    $found = $parser->extract($parser->normalize($text));
    $today = CarbonImmutable::today('Asia/Jakarta');
    $resolved = array_map(
        fn (array $mention): array => [$parser->resolve($mention, $mention['role'] === 'check_out' ? $today->addDay() : $today)?->toDateString(), $mention['role']],
        $found['dates'],
    );

    expect($resolved)->toBe($dates)->and($found['nights'])->toBe($nights)->and($found['rooms'])->toBe($rooms)->and($found['guests'])->toBe($guests);
})->with([
    ['besok untuk dua orang', [['2026-12-13', null]], null, null, 2],
    ['Kami berdua mau menginap lusa', [['2026-12-14', null]], null, null, 2],
    ['12-14 Desember, 2 kamar 4 orang', [['2026-12-12', 'check_in'], ['2026-12-14', 'check_out']], null, 2, 4],
    ['check in 20/12 check out 22/12/2026', [['2026-12-20', 'check_in'], ['2026-12-22', 'check_out']], null, null, null],
    ['tanggal 14 s.d. 16', [['2026-12-14', 'check_in'], ['2026-12-16', 'check_out']], null, null, null],
    ['hari ini sampai besok', [['2026-12-12', null], ['2026-12-13', 'check_out']], null, null, null],
    ['Senin 2 malam 1 kamar', [['2026-12-14', null]], 2, 1, null],
    ['nginap Hari Lahir Pancasila 1 Juni 2 malam', [['2027-06-01', null]], 2, null, null],
    ['17 Agustus hari lahir saya, besok 2 malam', [['2026-12-13', null]], 2, null, null],
    ['17 Agustus tanggal lahir saya, 20-22 Desember', [['2026-12-20', 'check_in'], ['2026-12-22', 'check_out']], null, null, null],
    ['17 Agustus tanggal lahir saya, 20 Desember 2 malam', [], 2, null, null],
    ['besok mau nginap, 17 Agustus hari lahir saya', [['2026-12-13', null]], null, null, null],
    ['check-in 20 Desember check-out 22 Desember, hari lahir istri', [['2026-12-20', 'check_in'], ['2026-12-22', 'check_out']], null, null, null],
    ['2026-12-20, tiga kamar untuk 6 orang', [['2026-12-20', null]], null, 3, 6],
    ['2 dewasa 1 anak', [], null, null, 3],
    ['3 Januari', [['2027-01-03', null]], null, null, null],
    ['11 Desember', [['2026-12-11', null]], null, null, null],
    ['31 November', [[null, null]], null, null, null],
    ['2 minggu lagi', [], null, null, null],
    [GeminiAssistant::SMOKE, [], null, null, null],
    ['Jam check-in dan check-out', [], null, null, null],
]);

it('menghitung subtotal extra bed terpisah, menangani status tidak tersedia/tidak diizinkan, penghapusan, dan draf admin', function (): void {
    // Tersedia: 2 extra bed untuk 2 malam = Rp900.000, terpisah dari subtotal kamar Rp1.500.000.
    [$confirm, $results, $handoff] = chatTurns(['12-14 Desember 2 kamar 4 orang 2 extra bed', 'ya', '1']);
    $draft = adminDraft(' untuk 12–14 Desember 2026, 2 kamar, 4 tamu, 2 extra bed.', ' Pilihan saya Deluxe Double. Mohon cek kembali ketersediaan dan harga akhirnya.');

    expect($confirm->state->stage)->toBe('confirm')->and($confirm->text)->toContain('• 2 extra bed')
        ->and($results->text)->toContain(
            '2 kamar, 4 tamu, 2 extra bed:',
            '1. Deluxe Double — perkiraan subtotal kamar Rp1.500.000; perkiraan subtotal extra bed Rp900.000',
        )->not->toContain('660.000')->not->toContain('350.000')
        ->and($handoff->action)->toBe('admin')->and($handoff->text)->toContain('Ringkasan: '.$draft, rawurlencode($draft));

    // Stok extra bed kurang pada malam kedua (minta 3, sisa 2).
    [, $shortage] = chatTurns(['12-14 Desember 2 kamar 4 orang 3 extra bed', 'ya']);
    expect($shortage->text)->toContain('1. Deluxe Double — perkiraan subtotal kamar Rp1.500.000; ketersediaan extra bed untuk tanggal ini perlu dikonfirmasi admin');

    // Varian yang tidak mengizinkan extra bed (Kamar Solo).
    [, $notAllowed] = chatTurns(['12-14 Desember 1 kamar 1 orang 1 extra bed', 'ya']);
    expect($notAllowed->text)->toContain('Kamar Solo — perkiraan subtotal kamar', 'varian ini tidak menyediakan extra bed');

    // Menghapus extra bed dengan "tanpa extra bed" memicu konfirmasi ulang tanpa extra bed.
    [, $cleared, $rechecked] = chatTurns(['12-14 Desember 2 kamar 4 orang 2 extra bed', 'tanpa extra bed', 'ya']);
    expect($cleared->state->stage)->toBe('confirm')->and($cleared->state->slots)->not->toHaveKey('extra_beds')
        ->and($cleared->text)->not->toContain('extra bed')
        ->and($rechecked->text)->toContain('1. Deluxe Double — perkiraan subtotal kamar Rp1.500.000')->not->toContain('subtotal extra bed');
});

it('membaca jumlah extra bed dari pesan bahasa Indonesia tanpa salah menangkap pertanyaan FAQ atau jumlah kamar', function (string $text, ?int $rooms, ?int $extraBeds): void {
    $parser = app(ChatParser::class);
    $found = $parser->extract($parser->normalize($text));

    expect($found['rooms'])->toBe($rooms)->and($found['extra_beds'])->toBe($extraBeds);
})->with([
    ['2 kamar 4 orang 2 extra bed', 2, 2],
    ['dua extrabed', null, 2],
    ['1 extra-bed', null, 1],
    ['2 kasur tambahan', null, 2],
    ['extra bed 2', null, 2],
    ['tanpa extra bed', null, 0],
    ['tidak pakai extrabed', null, 0],
    ['0 extra bed', null, 0],
    ['Mau pesan extra bed, 2 kamar 4 orang', 2, null],
    ['Berapa harga extra bed?', null, null],
    ['Apakah bisa tambah extra bed?', null, null],
]);
