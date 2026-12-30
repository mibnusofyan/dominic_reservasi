<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use App\Domain\Hotel\Hotel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;

/**
 * Mesin percakapan Dominic Hotel, dipakai bersama oleh worker WhatsApp dan simulator `chatbot:chat`.
 *
 * Satu giliran membaca keadaan percakapan dan teks tamu, lalu mengembalikan balasan dan keadaan berikutnya. Mesin
 * hanya membaca data publik hotel ID 1: ia tidak menyimpan, tidak mengirim pesan, dan tidak membuat booking.
 *
 * Urutan pemahaman: (1) perintah yang berlaku di setiap tahap, yaitu menu, batal, admin dan kata kunci menu;
 * (2) jawaban untuk tahap yang sedang berjalan, misalnya nomor pilihan, "ya" atau jumlah; (3) isian pencarian di
 * pesan mana pun; (4) niat memesan, yang diarahkan ke admin; (5) Gemini bila mode demo aktif dan teks lolos
 * penyaring data pribadi; selain itu menu. Setiap giliran ditambahkan ke riwayat konteks Gemini, dengan teks tamu
 * yang memuat data pribadi diganti penanda.
 *
 * @phpstan-import-type Found from ChatParser
 * @phpstan-import-type Trace from GeminiAssistant
 */
final class ChatEngine
{
    private const string GREETING = '/^(?:menu|mulai|start|kembali|bantuan|help|halo|hallo|helo|hai|hi|hello|hey|p|permisi|assalamualaikum|assalamu alaikum|(?:selamat\s+)?(?:pagi|siang|sore|malam))(?:\s+(?:dominic|admin|min|kak|ka|gan|mas|mbak|pak|bu))*$/u';

    private const string GREETING_START = '/^(?:halo|hallo|helo|hai|hi|hello|hey|permisi|assalamualaikum|selamat\s+(?:pagi|siang|sore|malam))\b/u';

    private const string RESET = '/^(?:batal|batalkan|ulang|ulangi|reset|mulai lagi|mulai ulang|hapus)$/u';

    private const string THANKS = '/^(?:(?:terima kasih|terimakasih|makasih|thanks|thank you|thx|tq)(?:\s+(?:banyak|ya|kak|min))*|ok terima kasih|oke terima kasih)$/u';

    private const string ADMIN = '/^(?:(?:tolong|saya|aku|mau|ingin|minta|bisa)\s+)*(?:(?:hubungi|chat|bicara|ngobrol|sambungkan|hubungkan)\s+(?:dengan\s+|ke\s+)?)?(?:admin|resepsionis|cs|operator|customer service)(?:\s+(?:saja|aja|dong|ya|hotel|dominic))*$/u';

    private const string BOOK = '/^(?:(?:saya|aku)\s+)?(?:(?:mau|ingin|pengen|jadi)\s+)?(?:pesan|booking|book|ambil|reservasi)(?:\s+(?:kamar|kamarnya|sekarang|saja|aja|ya|dong|yang ini|ini))*$/u';

    private const string CHOICE = '/^(?:(?:saya|aku|mau|ingin|pilih|ambil|pesan|booking|book|nomor|no|yang|kamar)\s+)*(\d{1,2})(?:\s+(?:saja|aja|ya|dong))*$/u';

    private const string YES = '/^(?:ya|iya|y|yes|ok|oke|okay|okey|betul|benar|lanjut|cek|cari|boleh|siap|sudah benar|ya benar|iya benar|ya cek|ya cari)$/u';

    private const string NO = '/^(?:tidak|tdk|bukan|salah|no|nggak|ngga|gak|enggak)$/u';

    /** Kata kunci menu yang berlaku di setiap tahap. Angka 1–4 hanya berlaku pada tahap menu. */
    private const array OPTIONS = [
        1 => '/^(?:info|informasi|informasi hotel|info hotel|tentang hotel|faq)$/u',
        2 => '/^(?:kamar|pilihan kamar|tipe kamar|jenis kamar|daftar kamar|lihat kamar)$/u',
        3 => '/^(?:harga|cek harga|tarif|ketersediaan|cek ketersediaan|cek harga dan ketersediaan|cek kamar|cek kamar kosong|kamar kosong)$/u',
    ];

    private const array QUESTIONS = [
        'check_in' => 'Tanggal berapa Anda ingin check-in? Contoh: besok, 20 Desember, atau 20/12.',
        'check_out' => 'Sampai tanggal berapa Anda menginap? Contoh: 22 Desember, atau 2 malam.',
        'rooms' => 'Berapa kamar yang Anda perlukan?',
        'guests' => 'Berapa orang yang akan menginap?',
    ];

    private const array BEDS = ['double' => 'ranjang double', 'twin' => 'dua ranjang terpisah (twin)', 'single' => 'ranjang single'];

    /** Urutan hasil pencarian: varian tersedia lebih dulu. */
    private const array STATUS_ORDER = ['available' => 0, 'rate_not_set' => 1, 'sold_out' => 2, 'too_small' => 3];

    public function __construct(
        private readonly DominicInventory $inventory,
        private readonly GeminiTools $tools,
        private readonly GeminiAssistant $assistant,
        private readonly ChatParser $parser,
        private readonly AdminHandoff $admin,
        private readonly PrivacyFilter $privacy,
    ) {}

    /** @param string|null $botPhone nomor WhatsApp bot, untuk mencegah tautan admin yang melingkar */
    public function reply(ChatState $state, string $text, ?string $botPhone = null): ChatTurn
    {
        $turn = $this->respond($state, $text, $botPhone);

        return $turn->withState($turn->state->remember($this->privacy->safe(trim($text)), $turn->text));
    }

    /**
     * Balasan singkat untuk pesan media (foto, stiker, pesan suara, dokumen, lokasi, kontak) tanpa mengunduh isi media
     * atau memanggil Gemini (U08). Keadaan percakapan yang sedang berjalan tetap dipertahankan.
     */
    public function unsupportedMedia(ChatState $state, ?string $botPhone = null): ChatTurn
    {
        $hotel = DominicInventory::activeHotel()->firstOrFail();
        $intro = 'Maaf, saat ini saya hanya bisa membaca pesan teks. Foto, stiker, pesan suara, dokumen atau lokasi belum dapat diproses.';
        $admin = $this->admin->message($hotel, $state, $botPhone);

        return new ChatTurn(
            $state,
            $intro."\n\nKetik *menu* untuk melihat pilihan layanan, atau teruskan ke admin bila perlu mengirim media:\n".$admin,
            'unsupported_media',
        );
    }

    private function respond(ChatState $state, string $text, ?string $botPhone): ChatTurn
    {
        $hotel = DominicInventory::activeHotel()->firstOrFail();
        $input = $this->parser->normalize($text);

        if ($input === '' || preg_match(self::GREETING, $input) === 1) {
            return $this->menu($state, $hotel);
        }
        if (preg_match(self::RESET, $input) === 1) {
            // Riwayat ikut dihapus: konteks Gemini dimulai lagi bersama isian.
            return $this->menu(new ChatState, $hotel, 'Isian pencarian sudah dihapus.', 'reset');
        }
        if (preg_match(self::THANKS, $input) === 1) {
            return new ChatTurn($state, 'Sama-sama. Ketik *menu* bila Anda memerlukan bantuan lain.', 'thanks');
        }
        if (preg_match(self::ADMIN, $input) === 1) {
            return $this->handoff($state, $hotel, $botPhone);
        }
        foreach (self::OPTIONS as $option => $pattern) {
            if (preg_match($pattern, $input) === 1) {
                return $this->option($option, $state, $hotel, $botPhone);
            }
        }

        $turn = $this->answer($state, $input, $hotel, $botPhone);
        if ($turn !== null) {
            return $turn;
        }
        $found = $this->parser->extract($input);
        if ($found !== ChatParser::NOTHING) {
            return $this->collect($state, $found, $hotel, $botPhone);
        }
        if (preg_match(self::BOOK, $input) === 1) {
            return $this->handoff($state, $hotel, $botPhone);
        }

        return $this->understand($state, $text, $input, $hotel, $botPhone);
    }

    /** Jawaban yang hanya bermakna pada tahap berjalan, atau null bila pesan perlu dibaca dengan cara lain. */
    private function answer(ChatState $state, string $input, Hotel $hotel, ?string $botPhone): ?ChatTurn
    {
        $number = preg_match('/^\d{1,3}$/', $input) === 1 ? (int) $input : null;

        switch ($state->stage) {
            case 'menu':
                return $number !== null && $number >= 1 && $number <= 4 ? $this->option($number, $state, $hotel, $botPhone) : null;
            case 'info':
                return $number === null ? null : $this->topic($state, $number);
            case 'rooms':
                return $number === null ? null : $this->room($state, $hotel, $number);
            case 'collect':
                $ask = $state->text('ask');
                $quantity = $this->parser->quantity($input);
                if (($ask === 'rooms' || $ask === 'guests') && $quantity !== null) {
                    return $this->collect($state, [$ask => $quantity] + ChatParser::NOTHING, $hotel, $botPhone);
                }
                if (($ask === 'check_in' || $ask === 'check_out') && preg_match('/^(?:tanggal |tgl )?(\d{1,2})$/u', $input, $day) === 1) {
                    $mention = ['kind' => 'day', 'value' => (int) $day[1], 'month' => null, 'year' => null, 'role' => $ask];

                    return $this->collect($state, ['dates' => [$mention]] + ChatParser::NOTHING, $hotel, $botPhone);
                }

                return null;
            case 'confirm':
                if (preg_match(self::YES, $input) === 1) {
                    return $this->search($state, $hotel, $botPhone);
                }
                if ($number !== null || preg_match(self::NO, $input) === 1) {
                    return new ChatTurn($state, 'Silakan kirim perubahan beserta keterangannya, misalnya “3 tamu”, “2 kamar”, atau “check-out 15 Desember”.', 'confirm');
                }

                return null;
            case 'results':
                if (preg_match(self::CHOICE, $input, $choice) === 1) {
                    return $this->choose($state, $hotel, $botPhone, (int) $choice[1]);
                }
                if (preg_match(self::BOOK, $input) === 1) {
                    return count($state->options()) === 1
                        ? $this->choose($state, $hotel, $botPhone, 1)
                        : new ChatTurn($state, 'Balas nomor kamar yang Anda pilih dari daftar di atas, misalnya *1*.', 'results');
                }

                return null;
        }

        return null;
    }

    private function option(int $option, ChatState $state, Hotel $hotel, ?string $botPhone): ChatTurn
    {
        return match ($option) {
            1 => $this->info($state, $hotel),
            2 => $this->rooms($state, $hotel),
            3 => $this->collect($state, ChatParser::NOTHING, $hotel, $botPhone, 'Saya bantu cek harga dan ketersediaan kamar.'),
            default => $this->handoff($state, $hotel, $botPhone),
        };
    }

    private function menu(ChatState $state, Hotel $hotel, ?string $intro = null, string $action = 'menu'): ChatTurn
    {
        $lines = $intro === null ? [] : [$intro];
        $lines[] = "Halo, ini asisten WhatsApp {$hotel->name}. Balas nomor atau kata kunci berikut:";
        $lines[] = '1. Informasi hotel';
        $lines[] = '2. Pilihan kamar';
        $lines[] = '3. Cek harga dan ketersediaan';
        $lines[] = '4. Hubungi admin';
        $lines[] = 'Ketik *menu* kapan saja untuk kembali ke daftar ini.';

        return new ChatTurn($state->with('menu', ['ask' => null, 'options' => null]), implode("\n", $lines), $action);
    }

    private function info(ChatState $state, Hotel $hotel): ChatTurn
    {
        $catalog = $this->inventory->catalog();
        $lines = [$hotel->name];
        if (filled($catalog['address'] ?? null)) {
            $lines[] = 'Alamat: '.$catalog['address'];
        }
        if (filled($catalog['maps_url'] ?? null)) {
            $lines[] = 'Peta: '.$catalog['maps_url'];
        }
        $facilities = $catalog['facilities'] ?? [];
        if (is_array($facilities) && $facilities !== []) {
            $lines[] = 'Fasilitas: '.implode(', ', $facilities).'.';
        }
        $topics = $this->tools->topics();
        if ($topics === []) {
            $lines[] = 'Untuk informasi lain, ketik *admin*.';
        } else {
            $lines[] = '';
            $lines[] = 'Balas nomor topik untuk membaca informasinya:';
            foreach ($topics as $id => $topic) {
                $lines[] = "{$id}. {$topic['question']}";
            }
        }

        return new ChatTurn($state->with('info', ['ask' => null, 'options' => null]), implode("\n", $lines), 'info');
    }

    private function topic(ChatState $state, int $id): ChatTurn
    {
        $topic = $this->tools->topics()[$id] ?? null;

        return $topic === null
            ? new ChatTurn($state, 'Nomor topik itu tidak ada. Balas nomor dari daftar, atau ketik *menu*.', 'info')
            : new ChatTurn($state, $topic['answer']."\n\nBalas nomor topik lain, atau ketik *menu*.", 'faq');
    }

    private function rooms(ChatState $state, Hotel $hotel): ChatTurn
    {
        $rooms = $this->inventory->catalog()['rooms'] ?? [];
        if (! is_array($rooms) || $rooms === []) {
            return new ChatTurn($state->with('menu', ['ask' => null, 'options' => null]), 'Daftar kamar belum tersedia saat ini. Ketik *admin* untuk bertanya langsung.', 'rooms');
        }
        $lines = ["Pilihan kamar di {$hotel->name}. Balas nomornya untuk melihat detail:"];
        $options = [];
        foreach ($rooms as $room) {
            $options[] = $room['id'];
            $lines[] = count($options).". {$room['name']} — untuk {$room['capacity']} orang";
        }

        return new ChatTurn($state->with('rooms', ['ask' => null, 'options' => $options]), implode("\n", $lines), 'rooms');
    }

    private function room(ChatState $state, Hotel $hotel, int $number): ChatTurn
    {
        $id = $state->options()[$number - 1] ?? null;
        // Setiap pilihan dibaca ulang untuk hotel 1 yang aktif, termasuk nomor dari daftar lama.
        $room = $id === null ? null : ($this->inventory->catalog($id)['rooms'][0] ?? null);
        if (! is_array($room)) {
            return new ChatTurn($state, 'Nomor kamar itu tidak ada di daftar. Balas nomor dari daftar, atau ketik *menu*.', 'rooms');
        }
        $lines = [
            $room['name'],
            "• Untuk {$room['capacity']} orang, ".(self::BEDS[$room['bed_type']] ?? 'ranjang '.$room['bed_type']),
            $room['includes_breakfast'] ? '• Termasuk sarapan' : '• Tanpa sarapan',
        ];
        if ($room['has_wifi']) {
            $lines[] = '• Wi-Fi tersedia';
        }
        $lines[] = $room['allows_extrabed'] ? '• Bisa ditambah extra bed' : '• Tanpa extra bed';
        $lines[] = '';
        $lines[] = 'Balas *2* untuk kamar lain, *3* untuk cek harga dan ketersediaan, atau *4* untuk hubungi admin.';

        return new ChatTurn($state->with('menu', ['ask' => null, 'options' => null]), implode("\n", $lines), 'room');
    }

    /**
     * Menerapkan isian baru, memeriksanya, lalu menanyakan isian yang masih kurang atau meminta konfirmasi. Setiap
     * perubahan menghapus hasil dan pilihan kamar sebelumnya, sehingga pencarian berikutnya memakai nilai terakhir.
     *
     * @param  Found  $found
     */
    private function collect(ChatState $state, array $found, Hotel $hotel, ?string $botPhone, ?string $intro = null, ?string $action = null): ChatTurn
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        $slots = $state->slots;
        $notes = $intro === null ? [] : [$intro];
        foreach (['rooms', 'guests'] as $key) {
            if ($found[$key] !== null && $found[$key] < 1) {
                $notes[] = 'Jumlah kamar dan tamu paling sedikit 1.';
            } elseif ($found[$key] !== null) {
                $slots[$key] = $found[$key];
            }
        }
        if ($found['extra_beds'] !== null) {
            if ($found['extra_beds'] === 0) {
                unset($slots['extra_beds']);
            } elseif ($found['extra_beds'] > 0) {
                $slots['extra_beds'] = $found['extra_beds'];
            }
        }
        [$checkIn, $checkOut] = $this->dates($state, $found, $today, $notes);
        $slots['check_in'] = $checkIn?->toDateString();
        $slots['check_out'] = $checkOut?->toDateString();
        // Jumlah malam disimpan sampai tanggal check-in diketahui.
        unset($slots['nights']);
        $nights = $found['nights'] ?? $state->number('nights');
        if ($nights !== null && $nights >= 1 && $checkIn === null && $checkOut === null) {
            $slots['nights'] = $nights;
        }
        $next = (new ChatState('collect', $slots, $state->history))->with('collect', ['ask' => null, 'options' => null, 'choice_id' => null, 'choice_name' => null]);

        $stay = $checkIn !== null && $checkOut !== null ? (int) $checkIn->diffInDays($checkOut) : 0;
        $maxExtraBeds = Config::integer('booking.max_extrabeds');
        if ($stay > Config::integer('booking.max_nights') || ($next->number('rooms') ?? 0) > Config::integer('booking.max_rooms')
            || ($next->number('guests') ?? 0) > Config::integer('booking.max_guests')
            || ($next->number('extra_beds') ?? 0) > $maxExtraBeds) {
            return $this->handoff($next, $hotel, $botPhone, implode("\n", [...$notes,
                'Pencarian daring melayani paling lama '.Config::integer('booking.max_nights').' malam, '.Config::integer('booking.max_rooms')
                .' kamar, '.Config::integer('booking.max_guests').' tamu dan '.$maxExtraBeds.' extra bed. Admin hotel akan membantu permintaan ini secara langsung.']));
        }

        foreach (self::QUESTIONS as $key => $question) {
            if (! isset($next->slots[$key])) {
                $known = $this->known($next);
                $lines = [...$notes, ...($known === null ? [] : [$known]), $question];

                return new ChatTurn($next->with('collect', ['ask' => $key]), implode("\n", $lines), $action ?? 'collect');
            }
        }

        $lines = [...$notes, 'Mohon periksa data pencarian berikut:', ...$this->summary($next),
            'Balas *ya* untuk mengecek harga dan ketersediaan, atau kirim perubahan, misalnya “3 tamu” atau “check-out 15 Desember”.'];

        return new ChatTurn($next->with('confirm'), implode("\n", $lines), $action ?? 'confirm');
    }

    /**
     * Tanggal check-in dan check-out sesudah isian baru diterapkan. Dua tanggal tanpa keterangan dibaca sebagai
     * check-in lalu check-out. Satu tanggal tanpa keterangan mengisi tanggal yang sedang ditanyakan; bila keduanya
     * sudah ada, masa inap digeser ke tanggal itu dengan jumlah malam yang sama.
     *
     * @param  Found  $found
     * @param  list<string>  $notes
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function dates(ChatState $state, array $found, CarbonImmutable $today, array &$notes): array
    {
        $checkIn = self::slotDate($state, 'check_in');
        $checkOut = self::slotDate($state, 'check_out');
        $stay = $checkIn !== null && $checkOut !== null ? (int) $checkIn->diffInDays($checkOut) : null;
        $roles = ['check_in' => null, 'check_out' => null];
        $loose = [];
        foreach ($found['dates'] as $mention) {
            if ($mention['role'] === 'check_in' || $mention['role'] === 'check_out') {
                $roles[$mention['role']] = $mention;
            } else {
                $loose[] = $mention;
            }
        }
        $move = false;
        if (count($loose) >= 2) {
            $roles['check_in'] ??= $loose[0];
            $roles['check_out'] ??= $loose[1];
        } elseif (count($loose) === 1) {
            $ask = $state->text('ask');
            $target = match (true) {
                // "18 Desember sampai 20 Desember" saat check-out ditanyakan: tanggal di depannya mengganti check-in.
                $ask === 'check_out' && $roles['check_out'] !== null && $found['dates'][0]['role'] === null => 'check_in',
                $ask === 'check_in' || $ask === 'check_out' => $ask,
                $roles['check_in'] !== null => 'check_out',
                $roles['check_out'] !== null || $checkIn === null => 'check_in',
                $checkOut === null => 'check_out',
                default => 'move',
            };
            $move = $target === 'move';
            $roles[$move ? 'check_in' : $target] ??= $loose[0];
        }

        if ($roles['check_in'] !== null) {
            $date = $this->parser->resolve($roles['check_in'], $today);
            if ($date === null) {
                $notes[] = 'Tanggal check-in itu tidak ada di kalender.';
            } else {
                $checkIn = $date;
                $checkOut = $move && $stay !== null ? $date->addDays($stay) : $checkOut;
            }
        }
        if ($roles['check_out'] !== null) {
            $date = $this->parser->resolve($roles['check_out'], ($checkIn ?? $today)->addDay());
            if ($date === null) {
                $notes[] = 'Tanggal check-out itu tidak ada di kalender.';
            } else {
                $checkOut = $date;
            }
        }
        // Jumlah malam melengkapi tanggal yang belum ada; tanggal check-out yang disebut dalam pesan yang sama didahulukan.
        $nights = $found['nights'] ?? $state->number('nights');
        if ($nights !== null && $nights < 1) {
            $notes[] = 'Lama menginap paling sedikit 1 malam.';
        } elseif ($nights !== null && ! $move && $checkIn !== null && $roles['check_out'] === null) {
            $checkOut = $checkIn->addDays($nights);
        } elseif ($nights !== null && ! $move && $checkIn === null && $checkOut !== null) {
            $checkIn = $checkOut->subDays($nights);
        }

        if ($checkIn !== null && $checkIn < $today) {
            // Tanggal yang sudah lama lewat bisa jadi tanggal lahir, jadi tidak diulang di balasan yang tersimpan.
            $notes[] = 'Tanggal check-in '.($checkIn < $today->subYear() ? 'itu' : self::day($checkIn)).' sudah lewat. Pilih tanggal mulai hari ini, '.self::day($today).'.';
            $checkIn = null;
            $checkOut = $checkOut !== null && $checkOut > $today ? $checkOut : null;
        }
        if ($checkIn === null && $checkOut !== null && $checkOut <= $today) {
            $notes[] = 'Tanggal check-out itu sudah lewat.';
            $checkOut = null;
        }
        if ($checkIn !== null && $checkOut !== null && $checkOut <= $checkIn) {
            $notes[] = 'Tanggal check-out harus sesudah check-in, '.self::day($checkIn).'.';
            $checkOut = null;
        }

        return [$checkIn, $checkOut];
    }

    private function search(ChatState $state, Hotel $hotel, ?string $botPhone): ChatTurn
    {
        $checkIn = $state->text('check_in');
        $checkOut = $state->text('check_out');
        $rooms = $state->number('rooms');
        $guests = $state->number('guests');
        $extraBeds = $state->number('extra_beds') ?? 0;
        if ($checkIn === null || $checkOut === null || $rooms === null || $guests === null) {
            return $this->collect($state, ChatParser::NOTHING, $hotel, $botPhone);
        }
        try {
            $result = $this->inventory->search($checkIn, $checkOut, $rooms, $guests, extraBeds: $extraBeds);
        } catch (ValidationException) {
            // Hari bisa berganti sejak isian dikonfirmasi; pemeriksaan ulang menanyakan tanggal yang tidak berlaku lagi.
            return $this->collect($state, ChatParser::NOTHING, $hotel, $botPhone);
        }
        if ($result['status'] === 'contact_admin') {
            return $this->handoff($state, $hotel, $botPhone, (string) $result['message']);
        }

        $variants = array_values((array) $result['variants']);
        usort($variants, static fn (array $a, array $b): int => self::STATUS_ORDER[$a['status']] <=> self::STATUS_ORDER[$b['status']]);
        $nights = (int) $result['nights'];
        $extraHeader = $extraBeds > 0 ? ", {$extraBeds} extra bed" : '';
        $lines = ['Hasil saat dicek untuk '.self::day($checkIn).' sampai '.self::day($checkOut)." ({$nights} malam), {$rooms} kamar, {$guests} tamu{$extraHeader}:"];
        $options = [];
        foreach ($variants as $variant) {
            // Varian dengan tarif yang belum terisi tetap bisa dipilih, karena admin yang mengonfirmasi harganya.
            if ($variant['status'] === 'available' || $variant['status'] === 'rate_not_set') {
                $options[] = $variant['id'];
                $detail = $variant['status'] === 'available'
                    ? 'perkiraan subtotal kamar '.self::rupiah((int) $variant['subtotal_idr'])
                    : 'tarif untuk tanggal ini perlu dikonfirmasi admin';
                if (is_array($variant['extra_bed'] ?? null)) {
                    $detail .= '; '.match ($variant['extra_bed']['status'] ?? null) {
                        'available' => 'perkiraan subtotal extra bed '.self::rupiah((int) $variant['extra_bed']['subtotal_idr']),
                        'not_allowed' => 'varian ini tidak menyediakan extra bed',
                        default => 'ketersediaan extra bed untuk tanggal ini perlu dikonfirmasi admin',
                    };
                }
                $lines[] = count($options).". {$variant['name']} — {$detail}";
            } else {
                $lines[] = "• {$variant['name']} — ".($variant['status'] === 'sold_out'
                    ? 'jatah daring belum cukup untuk seluruh tanggal'
                    : "kapasitas belum cukup untuk {$guests} tamu dalam {$rooms} kamar");
            }
        }
        $lines[] = match (true) {
            $variants === [] => 'Belum ada kamar yang bisa dicek secara daring. Ketik *admin* untuk dibantu langsung.',
            $options !== [] => 'Harga dan ketersediaan dapat berubah sampai dikonfirmasi admin. Balas nomor pilihan untuk menyiapkan pesan ke admin, atau kirim perubahan tanggal, jumlah kamar, atau tamu.',
            in_array('too_small', array_column($variants, 'status'), true) => 'Belum ada kamar yang bisa dipilih. Coba tambah jumlah kamar, misalnya “'.($rooms + 1).' kamar”, ubah tanggal, atau ketik *admin*.',
            default => 'Belum ada kamar yang bisa dipilih. Coba ubah tanggal, atau ketik *admin* untuk dibantu langsung.',
        };

        return new ChatTurn($state->with('results', ['ask' => null, 'options' => $options]), implode("\n", $lines), 'search');
    }

    private function choose(ChatState $state, Hotel $hotel, ?string $botPhone, int $number): ChatTurn
    {
        $options = $state->options();
        $id = $options[$number - 1] ?? null;
        if ($id === null) {
            return new ChatTurn($state, $options === []
                ? 'Belum ada kamar yang bisa dipilih. Kirim perubahan pencarian, atau ketik *admin*.'
                : 'Pilih nomor 1 sampai '.count($options).' dari daftar di atas, atau kirim perubahan pencarian.', 'results');
        }
        // Kamar dibaca ulang supaya pilihan dari hasil lama tetap milik hotel 1 yang aktif.
        $room = $this->inventory->catalog($id)['rooms'][0] ?? null;
        if (! is_array($room)) {
            return $this->collect($state, ChatParser::NOTHING, $hotel, $botPhone, 'Kamar itu sudah tidak tersedia. Silakan cek ulang.');
        }

        return $this->handoff($state->with('menu', ['choice_id' => $id, 'choice_name' => $room['name']]), $hotel, $botPhone, "Pilihan Anda: {$room['name']}.");
    }

    /** @param Trace|null $trace */
    private function handoff(ChatState $state, Hotel $hotel, ?string $botPhone, ?string $intro = null, string $action = 'admin', ?array $trace = null): ChatTurn
    {
        $next = $state->with('menu', ['ask' => null, 'options' => null]);

        return new ChatTurn($next, $this->admin->message($hotel, $next, $botPhone, $intro), $action, $trace);
    }

    /**
     * Pesan yang tidak dikenali. Pada mode demo, teks yang lolos penyaring data pribadi diteruskan ke Gemini bersama
     * keadaan dan riwayat singkat, lalu fungsi pilihannya dijalankan oleh mesin ini. Teks yang memuat data pribadi
     * diarahkan ke admin tanpa memanggil Gemini; selain itu tamu mendapat menu.
     */
    private function understand(ChatState $state, string $text, string $input, Hotel $hotel, ?string $botPhone): ChatTurn
    {
        if (! Config::boolean('whatsapp.gemini_demo')) {
            return $this->unknown($state, $input, $hotel);
        }
        $result = $this->assistant->reply($text, $state);
        $trace = $result['trace'];
        switch ($result['status']) {
            case 'ok':
                break;
            case 'private_data':
                return $this->handoff($state, $hotel, $botPhone, 'Pesan Anda tampaknya memuat data pribadi, seperti nomor, email atau nama lengkap. '
                    .'Demi keamanan, pesan itu tidak diteruskan ke asisten otomatis. Sampaikan data tersebut langsung kepada admin bila diperlukan.', 'private_data', $trace);
            case 'empty':
            case 'too_long':
                $turn = $this->unknown($state, $input, $hotel);

                return new ChatTurn($turn->state, $turn->text, $turn->action, $trace);
            default:
                $turn = $this->menu($state, $hotel, 'Maaf, saya belum bisa menjawab pertanyaan itu sekarang.', 'gemini_'.$result['status']);

                return new ChatTurn($turn->state, $turn->text, $turn->action, $trace);
        }
        $args = $result['args'];

        switch ($result['action']) {
            case 'admin':
                return $this->handoff($state, $hotel, $botPhone, trace: $trace);
            case 'availability':
                $found = ChatParser::NOTHING;
                foreach (['check_in', 'check_out'] as $role) {
                    if (is_string($args[$role] ?? null) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $args[$role], $date) === 1) {
                        $found['dates'][] = ['kind' => 'date', 'value' => (int) $date[3], 'month' => (int) $date[2], 'year' => (int) $date[1], 'role' => $role];
                    }
                }
                $found['rooms'] = is_int($args['rooms'] ?? null) ? $args['rooms'] : null;
                $found['guests'] = is_int($args['guests'] ?? null) ? $args['guests'] : null;
                $found['extra_beds'] = is_int($args['extra_beds'] ?? null) ? $args['extra_beds'] : null;
                $turn = $this->collect($state, $found, $hotel, $botPhone, action: 'gemini_availability');

                return new ChatTurn($turn->state, $turn->text, $turn->action, $trace);
            case 'clarify':
                $field = $args['field'] ?? null;
                $next = is_string($field) && isset(self::QUESTIONS[$field]) ? $state->with('collect', ['ask' => $field, 'options' => null]) : $state;

                return new ChatTurn($next, $result['text'], 'gemini_clarify', $trace);
            default:
                return new ChatTurn($state, $result['text']."\n\nKetik *menu* untuk pilihan lain.", 'gemini_'.$result['action'], $trace);
        }
    }

    /** Menu untuk pesan yang tidak dikenali; sapaan pembuka tidak perlu permintaan maaf. */
    private function unknown(ChatState $state, string $input, Hotel $hotel): ChatTurn
    {
        return preg_match(self::GREETING_START, $input) === 1
            ? $this->menu($state, $hotel)
            : $this->menu($state, $hotel, 'Maaf, saya belum memahami pesan itu.', 'fallback');
    }

    /** Ringkasan isian yang sudah diketahui, atau null bila belum ada. */
    private function known(ChatState $state): ?string
    {
        $parts = [];
        if (($checkIn = $state->text('check_in')) !== null) {
            $parts[] = 'check-in '.self::day($checkIn);
        }
        if (($checkOut = $state->text('check_out')) !== null) {
            $parts[] = 'check-out '.self::day($checkOut);
        }
        if (($nights = $state->number('nights')) !== null) {
            $parts[] = "{$nights} malam";
        }
        if (($rooms = $state->number('rooms')) !== null) {
            $parts[] = "{$rooms} kamar";
        }
        if (($guests = $state->number('guests')) !== null) {
            $parts[] = "{$guests} tamu";
        }
        if (($extraBeds = $state->number('extra_beds')) !== null && $extraBeds > 0) {
            $parts[] = "{$extraBeds} extra bed";
        }

        return $parts === [] ? null : 'Tercatat: '.implode('; ', $parts).'.';
    }

    /** @return list<string> */
    private function summary(ChatState $state): array
    {
        $checkIn = (string) $state->text('check_in');
        $checkOut = (string) $state->text('check_out');
        $nights = (int) CarbonImmutable::parse($checkIn, 'Asia/Jakarta')->diffInDays(CarbonImmutable::parse($checkOut, 'Asia/Jakarta'));

        $lines = [
            '• Check-in: '.self::day($checkIn),
            '• Check-out: '.self::day($checkOut)." ({$nights} malam)",
            '• '.$state->number('rooms').' kamar untuk '.$state->number('guests').' tamu',
        ];
        if (($extraBeds = $state->number('extra_beds')) !== null && $extraBeds > 0) {
            $lines[] = "• {$extraBeds} extra bed";
        }

        return $lines;
    }

    private static function slotDate(ChatState $state, string $key): ?CarbonImmutable
    {
        $date = $state->text($key);

        return $date === null ? null : CarbonImmutable::parse($date, 'Asia/Jakarta');
    }

    /** Tanggal kalender WIB dalam bahasa Indonesia, misalnya "Sabtu, 12 Desember 2026". */
    private static function day(CarbonImmutable|string $date): string
    {
        return IndonesianDate::long($date);
    }

    private static function rupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }
}
