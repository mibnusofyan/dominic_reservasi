<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Carbon\CarbonImmutable;

/**
 * Membaca isian pencarian dari pesan berbahasa Indonesia tanpa layanan luar: tanggal (hari ini, besok, lusa, nama
 * hari, 12 Desember, 12-14 Desember, 12/12, 2026-12-12, tanggal 14), jumlah malam, kamar dan tamu.
 *
 * Tanggal dikembalikan sebagai sebutan yang belum dipetakan ke kalender, karena tahunnya bergantung pada acuan:
 * check-in diukur dari hari ini, check-out dari hari sesudah check-in. Kata di depan tanggal menentukan perannya,
 * misalnya "check-out 15 Desember" atau "sampai lusa". Tanggal lahir tidak dibaca sebagai tanggal menginap.
 *
 * @phpstan-type Mention array{kind: string, value: int, month: int|null, year: int|null, role: string|null}
 * @phpstan-type Found array{dates: list<Mention>, nights: int|null, rooms: int|null, guests: int|null, extra_beds: int|null}
 */
final class ChatParser
{
    /** @var Found */
    public const array NOTHING = ['dates' => [], 'nights' => null, 'rooms' => null, 'guests' => null, 'extra_beds' => null];

    private const array MONTHS = [
        'januari' => 1, 'january' => 1, 'jan' => 1, 'februari' => 2, 'pebruari' => 2, 'february' => 2, 'feb' => 2,
        'maret' => 3, 'march' => 3, 'mar' => 3, 'april' => 4, 'apr' => 4, 'mei' => 5, 'may' => 5,
        'juni' => 6, 'june' => 6, 'jun' => 6, 'juli' => 7, 'july' => 7, 'jul' => 7,
        'agustus' => 8, 'august' => 8, 'agu' => 8, 'agt' => 8, 'ags' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9, 'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nopember' => 11, 'nov' => 11, 'nop' => 11, 'desember' => 12, 'december' => 12, 'des' => 12, 'dec' => 12,
    ];

    private const array WEEKDAYS = ['senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, 'sabtu' => 6, 'minggu' => 7, 'ahad' => 7];

    private const array RELATIVE = ['hari ini' => 0, 'malam ini' => 0, 'nanti malam' => 0, 'besok' => 1, 'besuk' => 1, 'lusa' => 2];

    private const array NUMBERS = [
        'satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5, 'enam' => 6, 'tujuh' => 7, 'delapan' => 8, 'sembilan' => 9, 'sepuluh' => 10,
    ];

    /** Kata yang menandai tanggal sesudahnya sebagai tanggal menginap. */
    private const string STAY = '(?:check|cek|nginap|nginep|menginap|inap|booking|pesan|reservasi|kamar|harga)';

    /** "Bayi baru lahir" dan Hari Lahir Pancasila bukan keterangan tanggal lahir. */
    private const string BIRTH = '(?<!baru )\b(?:lahir|lahirnya|kelahiran)\b(?!\s+pancasila)';

    /**
     * Kata "lahir" tepat sebelum tanggalnya, misalnya "lahir di Tegal tanggal". Pada "lahir bulan lalu, mau menginap
     * tanggal", tanggal berikutnya bukan tanggal lahir. Tanda # adalah pengganti tanggal lain di dates().
     */
    public const string BORN = self::BIRTH.'(?:[^\p{L}\d\n#]+(?!(?:lalu|kemarin|mau|ingin|lahir|lahirnya|kelahiran|'.self::STAY.')\b)\p{L}+){0,4}[^\p{L}\d\n#]*';

    /**
     * Kata "lahir" tepat sesudah tanggalnya, misalnya "itu tanggal lahir saya". Pada "20 Desember, tanggal lahir saya
     * 17 Agustus 1990", kata itu milik tanggal berikutnya, yang diganti ~ oleh dates() karena tahunnya sudah lewat. Tanpa
     * tahun, kedua tanggal dianggap tanggal lahir supaya bot tidak salah pilih.
     */
    private const string BORN_AFTER = '[\s-]*(?:(?:itu|ini|adalah)\s+)?(?:(?:tanggal|tgl|hari)\s+)?(?!'.self::BORN.'(?:~|\d{4}))'.self::BIRTH;

    private const string NUMBER = '(\d{1,3}|satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan|sepuluh)';

    /** Huruf kecil, tanpa tanda baca selain / dan -, satu spasi di antara kata. "s.d." dan "s/d" menjadi "sampai". */
    public function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = str_replace(['’', "'", '`'], '', $text);
        $text = (string) preg_replace('~\bs\s*[./]\s*d\b\.?~u', ' sampai ', $text);
        $text = (string) preg_replace('/[–—−]/u', '-', $text);
        $text = (string) preg_replace('~[^\pL\pN/\- ]+~u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Isian pencarian dari teks yang sudah dinormalisasi. Tamu dijumlahkan, misalnya "2 dewasa 1 anak" menjadi 3.
     *
     * @return Found
     */
    public function extract(string $text): array
    {
        ['dates' => $dates, 'rest' => $text] = $this->dates($text);

        $guests = null;
        if (preg_match_all('/\b'.self::NUMBER.'\s*(?:orang|org|orng|tamu|dewasa|anak|pax)\b/u', $text, $matches) > 0) {
            $guests = array_sum(array_map(self::count(...), $matches[1]));
        } elseif (preg_match('/\bber(dua|tiga|empat|lima|enam|tujuh|delapan|sembilan|sepuluh)\b/u', $text, $match) === 1) {
            $guests = self::NUMBERS[$match[1]];
        }

        $extraBeds = null;
        $extraUnit = '(?:extra[\s-]?beds?|ekstra[\s-]?beds?|kasur\s+tambahan)';
        $extraNumber = '(nol|\d{1,3}|satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan|sepuluh)';
        if (preg_match('/\b(?:tanpa|tidak\s+(?:pakai|perlu|butuh)|(?:nggak|ngga|gak|ga|enggak)\s+(?:pakai|perlu|butuh)|hapus|batal(?:kan)?)\s+'.$extraUnit.'\b/u', $text) === 1) {
            $extraBeds = 0;
        } elseif (preg_match('/\b'.$extraNumber.'\s*(?:unit\s+|buah\s+)?'.$extraUnit.'\b/u', $text, $match) === 1
            || preg_match('/\b'.$extraUnit.'\s+'.$extraNumber.'(?!\s*(?:kamar|kmr|orang|org|orng|tamu|dewasa|anak|pax|malam)\b)\b/u', $text, $match) === 1) {
            $extraBeds = $match[1] === 'nol' ? 0 : self::count($match[1]);
        }

        return [
            'dates' => $dates,
            'nights' => preg_match('/\b'.self::NUMBER.'\s*malam\b/u', $text, $match) === 1 ? self::count($match[1]) : null,
            'rooms' => preg_match('/\b'.self::NUMBER.'\s*(?:kamar|kmr)\b/u', $text, $match) === 1 ? self::count($match[1]) : null,
            'guests' => $guests,
            'extra_beds' => $extraBeds,
        ];
    }

    /**
     * Apakah pesan memuat tanggal lahir. Bentuk "17-08 lahir" diperiksa terpisah karena tanpa tahun, sehingga tidak
     * dibaca sebagai tanggal.
     */
    public function hasBirthDate(string $text): bool
    {
        $text = $this->normalize($text);

        return $this->dates($text)['birth'] || preg_match('/\b\d{1,2}[ -]\d{1,2}'.self::BORN_AFTER.'/u', $text) === 1;
    }

    /**
     * Sebutan tanggal menginap menurut urutannya, apakah pesan memuat tanggal lahir, dan sisa teks dengan setiap tanggal
     * diganti # atau, bila tahunnya sudah lewat, ~.
     *
     * @return array{dates: list<Mention>, birth: bool, rest: string}
     */
    private function dates(string $text): array
    {
        /** @var array<int, array{int, list<Mention>}> $found panjang teks dan sebutannya, menurut posisi di teks */
        $found = [];
        $original = $text;
        $months = implode('|', array_keys(self::sortedByLength(self::MONTHS)));
        // Nama hari tepat di depan tanggal, misalnya "Jumat 18 Desember" atau "Sabtu tanggal 19", adalah bagian dari tanggal
        // itu, sehingga kata di depannya menerangkan tanggalnya. Bila keduanya tidak cocok, tanggalnya yang dipakai, karena
        // balasan bot menyebut nama hari yang benar.
        $weekday = '(?:(?:'.implode('|', array_keys(self::WEEKDAYS)).')\s+(?:(?:tanggal|tgl)\s+)?)';
        $patterns = [
            '/\b'.$weekday.'?(\d{4})-(\d{1,2})-(\d{1,2})\b/' => fn (array $m): array => [self::date((int) $m[3][0], (int) $m[2][0], (int) $m[1][0])],
            '/\b'.$weekday.'?(\d{1,2})-(\d{1,2})-(\d{4})\b/' => fn (array $m): array => [self::date((int) $m[1][0], (int) $m[2][0], (int) $m[3][0])],
            "/\\b{$weekday}?(\\d{1,2})\\s*(?:-|sampai|hingga|sd|s d)\\s*(\\d{1,2})\\s+({$months})(?:\\s+(\\d{4}))?\\b/u" => fn (array $m): array => [
                self::date((int) $m[1][0], self::MONTHS[$m[3][0]], self::year($m[4][0] ?? ''), 'check_in'),
                self::date((int) $m[2][0], self::MONTHS[$m[3][0]], self::year($m[4][0] ?? ''), 'check_out'),
            ],
            // "Jumat 25 sampai Minggu 27 Desember". Kedua angka harus didahului nama hari, karena pada "kamar 2 sampai Minggu
            // 20 Desember" angka pertama bukan tanggal. Pada "Kamis 31 sampai Sabtu 2 Januari", 31 ada di bulan sebelumnya.
            "/\\b{$weekday}(\\d{1,2})\\s*(?:-|sampai|hingga|sd|s d)\\s*(?:hari\\s+)?{$weekday}(\\d{1,2})\\s+({$months})(?:\\s+(\\d{4}))?\\b/u" => function (array $m): array {
                [$first, $last, $month, $year] = [(int) $m[1][0], (int) $m[2][0], self::MONTHS[$m[3][0]], self::year($m[4][0] ?? '')];
                [$firstMonth, $firstYear] = match (true) {
                    $first <= $last => [$month, $year],
                    $month > 1 => [$month - 1, $year],
                    default => [12, $year === null ? null : $year - 1],
                };

                return [self::date($first, $firstMonth, $firstYear, 'check_in'), self::date($last, $month, $year, 'check_out')];
            },
            "/\\b{$weekday}?(\\d{1,2})\\s+({$months})(?:\\s+(\\d{4}))?\\b/u" => fn (array $m): array => [self::date((int) $m[1][0], self::MONTHS[$m[2][0]], self::year($m[3][0] ?? ''))],
            '~\b'.$weekday.'?(\d{1,2})/(\d{1,2})(?:/(\d{4}|\d{2}))?\b~' => fn (array $m): array => [self::date((int) $m[1][0], (int) $m[2][0], self::year($m[3][0] ?? ''))],
            '/\b(hari ini|malam ini|nanti malam|besok|besuk|lusa)\b/u' => fn (array $m): array => [self::mention('relative', self::RELATIVE[$m[1][0]])],
            '/\b'.$weekday.'?(?:tanggal|tgl)\s+(\d{1,2})\s*(?:-|sampai|hingga|sd)\s*(\d{1,2})\b/u' => fn (array $m): array => [
                self::mention('day', (int) $m[1][0], 'check_in'), self::mention('day', (int) $m[2][0], 'check_out'),
            ],
            '/\b'.$weekday.'?(?:tanggal|tgl)\s+(\d{1,2})\b/u' => fn (array $m): array => [self::mention('day', (int) $m[1][0])],
            // Terakhir, supaya yang tersisa hanya nama hari tanpa tanggal di belakangnya.
            '/\b(senin|selasa|rabu|kamis|jumat|sabtu|ahad|minggu(?!\s+(?:depan|ini|lalu|kemarin)))\b/u' => fn (array $m): array => [self::mention('weekday', self::WEEKDAYS[$m[1][0]])],
        ];
        foreach ($patterns as $pattern => $make) {
            if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches as $match) {
                [$words, $offset] = $match[0];
                // "2 minggu" berarti dua pekan, bukan hari Minggu.
                if ($words === 'minggu' && preg_match('/(?:\d|satu|dua|tiga|empat|lima)\s*$/u', substr($original, 0, $offset)) === 1) {
                    continue;
                }
                $mentions = $make($match);
                $found[$offset] = [strlen($words), $mentions];
                // Pengganti sepanjang teks aslinya: pola berikutnya tidak membaca angka yang sama dua kali, dan posisi
                // sebutan tetap sesuai teks asli. Rentang, yang perannya sudah diisi polanya, bukan tanggal lahir.
                $mask = $mentions[0]['role'] === null && self::isPast($mentions[0]) ? '~' : '#';
                $text = substr_replace($text, str_repeat($mask, strlen($words)), $offset, strlen($words));
            }
        }
        ksort($found);

        $dates = [];
        $birth = false;
        foreach ($found as $offset => [$length, $mentions]) {
            // Cukup kata-kata terdekat, supaya pesan panjang yang penuh tanggal tetap cepat dibaca.
            $before = mb_substr(substr($original, 0, $offset), -120);
            if (self::isBirthDate($mentions, $before, substr($text, $offset + $length), $original)) {
                $birth = true;
                // "Nginap 17 Agustus, hari lahir istri saya" memuat tanggal lahir yang sekaligus tanggal menginap.
                if (! self::isStayDate($before, $dates === [])) {
                    continue;
                }
            }
            foreach ($mentions as $mention) {
                $mention['role'] ??= self::role($before);
                $dates[] = $mention;
            }
        }

        return ['dates' => $dates, 'birth' => $birth, 'rest' => $text];
    }

    /** Jumlah dari jawaban singkat, misalnya "2", "dua" atau "3 saja". */
    public function quantity(string $text): ?int
    {
        return preg_match('/^'.self::NUMBER.'(?:\s+(?:saja|aja|ya|dong))?$/u', $text, $match) === 1 ? self::count($match[1]) : null;
    }

    /**
     * Tanggal kalender untuk sebutan, paling awal pada $floor. Tanggal tanpa tahun yang lewat lebih dari sebulan dibaca
     * untuk tahun berikutnya; yang baru saja lewat tetap pada tahun ini, supaya mesin bisa menyebut tanggal itu sudah
     * lewat. Null bila tanggal tidak ada di kalender.
     *
     * @param  Mention  $mention
     */
    public function resolve(array $mention, CarbonImmutable $floor): ?CarbonImmutable
    {
        $floor = $floor->startOfDay();
        $value = $mention['value'];

        switch ($mention['kind']) {
            case 'relative':
                return CarbonImmutable::today('Asia/Jakarta')->addDays($value);
            case 'weekday':
                return $floor->addDays(($value - $floor->dayOfWeekIso + 7) % 7);
            case 'day':
                for ($i = 0; $i < 3; $i++) {
                    $month = $floor->startOfMonth()->addMonths($i);
                    if (checkdate($month->month, $value, $month->year) && $month->setDay($value) >= $floor) {
                        return $month->setDay($value);
                    }
                }

                return null;
        }

        $month = $mention['month'] ?? 0;
        $year = $mention['year'] ?? $floor->year;
        if (! checkdate($month, $value, $year)) {
            // 29 Februari tanpa tahun mungkin baru ada pada tahun berikutnya.
            if ($mention['year'] !== null || ! checkdate($month, $value, ++$year)) {
                return null;
            }
        }
        $date = CarbonImmutable::parse(sprintf('%04d-%02d-%02d', $year, $month, $value), 'Asia/Jakarta');
        if ($mention['year'] === null && $date < $floor->subMonth() && checkdate($month, $value, $year + 1)) {
            $date = $date->addYear();
        }

        return $date;
    }

    /** Peran tanggal dari kata sebelumnya: check-in, check-out, atau null bila tidak disebut. */
    private static function role(string $before): ?string
    {
        $before = (string) preg_replace('/(?:\s*\b(?:tanggal|tgl|hari|pada|nya|jadi|ke|di|tanggalnya)\b)+\s*$/u', '', rtrim($before));
        $before = rtrim($before);

        return match (true) {
            preg_match('/(?:check\s?-?\s?out|cek\s?-?\s?out|checkout|keluar|pulang|sampai|hingga|sd|s d|-)$/u', $before) === 1 => 'check_out',
            preg_match('/(?:check\s?-?\s?in|cek\s?-?\s?in|checkin|masuk|datang|tiba|mulai|dari)$/u', $before) === 1 => 'check_in',
            default => null,
        };
    }

    /**
     * Tanggal lahir: kata "lahir" berada tepat di depan atau di belakang tanggal, atau tahunnya sudah lewat di pesan yang
     * menyebut kelahiran. Rentang seperti "20-22 Desember" bukan tanggal lahir, tetapi "tanggal 17-8" bisa berarti 17
     * Agustus.
     *
     * @param  list<Mention>  $mentions
     * @param  string  $after  teks sesudah tanggal, dengan tanggal lain diganti seperti pada dates()
     */
    private static function isBirthDate(array $mentions, string $before, string $after, string $text): bool
    {
        $mention = $mentions[0];
        $isRange = count($mentions) > 1 && ($mention['kind'] === 'date' || $mentions[1]['value'] > 12);
        if ($isRange || ! in_array($mention['kind'], ['date', 'day'], true)) {
            return false;
        }

        return preg_match('/'.self::BORN.'$/u', $before) === 1
            || preg_match('/^'.self::BORN_AFTER.'/u', $after) === 1
            || (self::isPast($mention) && preg_match('/\b(?:lahir|lahirnya|kelahiran|ttl|dob|born)\b/u', $text) === 1);
    }

    /**
     * Kata di depan tanggal menandainya sebagai tanggal menginap. Selain "check-out", kata itu hanya berlaku untuk tanggal
     * menginap pertama: pada "besok mau nginap, 17 Agustus hari lahir saya", kata "nginap" milik "besok".
     */
    private static function isStayDate(string $before, bool $isFirst): bool
    {
        // Tanda hubung pada "TTL - 17-08-1990" bukan keterangan "sampai".
        $before = (string) preg_replace('/[\s-]+/u', ' ', $before);
        $role = self::role($before);
        if ($role === 'check_out') {
            return true;
        }

        return $isFirst && ($role === 'check_in'
            || preg_match('/\b'.self::STAY.'\b(?: (?!(?:lahir|lahirnya|kelahiran|ttl|dob|born)\b)\p{L}+){0,2}(?: (?:tanggal|tgl))? ?$/u', $before) === 1);
    }

    /**
     * Tahunnya ditulis dan sudah lewat.
     *
     * @param  Mention  $mention
     */
    private static function isPast(array $mention): bool
    {
        return $mention['year'] !== null && $mention['year'] < CarbonImmutable::today('Asia/Jakarta')->year;
    }

    /** @return Mention */
    private static function date(int $day, int $month, ?int $year, ?string $role = null): array
    {
        return ['kind' => 'date', 'value' => $day, 'month' => $month, 'year' => $year, 'role' => $role];
    }

    /** @return Mention */
    private static function mention(string $kind, int $value, ?string $role = null): array
    {
        return ['kind' => $kind, 'value' => $value, 'month' => null, 'year' => null, 'role' => $role];
    }

    /** Tahun dua angka: "26" berarti 2026, sedangkan "90" berarti 1990 karena terlalu jauh untuk tanggal menginap. */
    private static function year(string $year): ?int
    {
        return match (strlen($year)) {
            0 => null,
            2 => (int) $year + ((int) $year < 40 ? 2000 : 1900),
            default => (int) $year,
        };
    }

    private static function count(string $number): int
    {
        return self::NUMBERS[$number] ?? (int) $number;
    }

    /**
     * Nama bulan terpanjang lebih dulu, supaya "desember" tidak terpotong menjadi "des".
     *
     * @param  array<string, int>  $names
     * @return array<string, int>
     */
    private static function sortedByLength(array $names): array
    {
        uksort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $names;
    }
}
