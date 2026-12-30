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

    /**
     * Kata "lahir" tepat sebelum tanggalnya, misalnya "lahir di Tegal tanggal". "Bayi baru lahir" tidak termasuk, begitu
     * pula "lahir bulan lalu, mau menginap tanggal", karena tanggal berikutnya bukan tanggal lahir.
     */
    public const string BORN = '(?<!baru )\b(?:lahir|lahirnya|kelahiran)\b(?:[^\p{L}\d\n]+(?!(?:lalu|kemarin|mau|ingin|check|cek|nginap|nginep|menginap|inap|booking|pesan)\b)\p{L}+){0,4}[^\p{L}\d\n]*';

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
        /** @var array<int, Mention> $mentions sebutan tanggal menurut posisinya di teks */
        $mentions = [];
        $original = $text;
        $months = implode('|', array_keys(self::sortedByLength(self::MONTHS)));
        $patterns = [
            '/\b(\d{4})-(\d{1,2})-(\d{1,2})\b/' => fn (array $m): array => [self::date((int) $m[3][0], (int) $m[2][0], (int) $m[1][0])],
            '/\b(\d{1,2})-(\d{1,2})-(\d{4})\b/' => fn (array $m): array => [self::date((int) $m[1][0], (int) $m[2][0], (int) $m[3][0])],
            "/\\b(\\d{1,2})\\s*(?:-|sampai|hingga|sd|s d)\\s*(\\d{1,2})\\s+({$months})(?:\\s+(\\d{4}))?\\b/u" => fn (array $m): array => [
                self::date((int) $m[1][0], self::MONTHS[$m[3][0]], self::year($m[4][0] ?? ''), 'check_in'),
                self::date((int) $m[2][0], self::MONTHS[$m[3][0]], self::year($m[4][0] ?? ''), 'check_out'),
            ],
            "/\\b(\\d{1,2})\\s+({$months})(?:\\s+(\\d{4}))?\\b/u" => fn (array $m): array => [self::date((int) $m[1][0], self::MONTHS[$m[2][0]], self::year($m[3][0] ?? ''))],
            '~\b(\d{1,2})/(\d{1,2})(?:/(\d{4}|\d{2}))?\b~' => fn (array $m): array => [self::date((int) $m[1][0], (int) $m[2][0], self::year($m[3][0] ?? ''))],
            '/\b(hari ini|malam ini|nanti malam|besok|besuk|lusa)\b/u' => fn (array $m): array => [self::mention('relative', self::RELATIVE[$m[1][0]])],
            '/\b(senin|selasa|rabu|kamis|jumat|sabtu|ahad|minggu(?!\s+(?:depan|ini|lalu|kemarin)))\b/u' => fn (array $m): array => [self::mention('weekday', self::WEEKDAYS[$m[1][0]])],
            '/\b(?:tanggal|tgl)\s+(\d{1,2})\s*(?:-|sampai|hingga|sd)\s*(\d{1,2})\b/u' => fn (array $m): array => [
                self::mention('day', (int) $m[1][0], 'check_in'), self::mention('day', (int) $m[2][0], 'check_out'),
            ],
            '/\b(?:tanggal|tgl)\s+(\d{1,2})\b/u' => fn (array $m): array => [self::mention('day', (int) $m[1][0])],
        ];
        foreach ($patterns as $pattern => $make) {
            if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches as $match) {
                [$words, $offset] = $match[0];
                $before = substr($original, 0, $offset);
                // "2 minggu" berarti dua pekan, bukan hari Minggu.
                if (str_starts_with($words, 'minggu') && preg_match('/(?:\d|satu|dua|tiga|empat|lima)\s*$/u', $before) === 1) {
                    continue;
                }
                $role = self::role($before);
                foreach ($make($match) as $index => $mention) {
                    if (self::isBirthDate($mention, $role, $before, $original)) {
                        continue;
                    }
                    $mention['role'] ??= $role;
                    $mentions[$offset + $index] = $mention;
                }
                // Pengganti sepanjang teks aslinya: pola berikutnya tidak membaca angka yang sama dua kali, dan posisi
                // sebutan tetap sesuai teks asli.
                $text = substr_replace($text, str_repeat('#', strlen($words)), $offset, strlen($words));
            }
        }
        ksort($mentions);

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
            'dates' => array_values($mentions),
            'nights' => preg_match('/\b'.self::NUMBER.'\s*malam\b/u', $text, $match) === 1 ? self::count($match[1]) : null,
            'rooms' => preg_match('/\b'.self::NUMBER.'\s*(?:kamar|kmr)\b/u', $text, $match) === 1 ? self::count($match[1]) : null,
            'guests' => $guests,
            'extra_beds' => $extraBeds,
        ];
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
     * Tanggal lahir: pesan menyebut kelahiran dan tahunnya sudah lewat, atau kata "lahir" berada tepat di depan tanggal.
     * Tanggal yang diberi keterangan seperti "check-in" tetap tanggal menginap.
     *
     * @param  Mention  $mention
     */
    private static function isBirthDate(array $mention, ?string $role, string $before, string $text): bool
    {
        if ($mention['year'] !== null && $mention['year'] < CarbonImmutable::today('Asia/Jakarta')->year
            && preg_match('/\b(?:lahir|lahirnya|kelahiran|ttl|dob|born)\b/u', $text) === 1) {
            return true;
        }

        return $role === null && in_array($mention['kind'], ['date', 'day'], true)
            && preg_match('/'.self::BORN.'$/u', $before) === 1;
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
