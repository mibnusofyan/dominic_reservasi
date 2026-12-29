<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SplFileObject;

final class GeminiTools
{
    public const VERSION = 'dm-tools-v1';

    private const FIELDS = [
        'faq' => ['topic' => 'INTEGER'],
        'catalog' => [],
        'availability' => ['check_in' => 'STRING', 'check_out' => 'STRING', 'rooms' => 'INTEGER', 'guests' => 'INTEGER'],
        'admin' => [],
        'clarify' => ['field' => 'STRING'],
    ];

    private const OPTIONAL = ['availability' => ['room_id' => 'INTEGER', 'extra_beds' => 'INTEGER']];

    public function __construct(private DominicInventory $inventory) {}

    /** @return array<int, array{question:string,answer:string}> */
    public function topics(): array
    {
        $file = new SplFileObject(base_path('docs/chatbot/data/faq-operasional.csv'));
        $file->fgetcsv(escape: '');
        $topics = [];
        while (! $file->eof()) {
            $row = $file->fgetcsv(escape: '');
            if (($row[1] ?? '') === '1') {
                $topics[(int) $row[0]] = ['question' => $row[3], 'answer' => $row[4]];
            }
        }

        return $topics;
    }

    /**
     * Deklarasi fungsi untuk Gemini, dalam format skema Gemini API.
     *
     * @return list<array{name: string, description: string, parameters?: array{type: string, properties: array<string, array{type: string}>, required: list<string>}}>
     */
    public function declarations(): array
    {
        $descriptions = [
            'faq' => 'Baca topik FAQ resmi berdasarkan ID.',
            'catalog' => 'Lihat fasilitas dan pilihan kamar Dominic.',
            'availability' => 'Periksa harga dan stok hanya jika check_in, check_out (YYYY-MM-DD), rooms dan guests semuanya sudah disebut jelas; jangan menebak jumlah kamar atau tamu.',
            'admin' => 'Tawarkan resepsionis untuk permintaan reservasi, bantuan manusia, atau hal di luar cakupan.',
            'clarify' => 'Tanyakan satu isian wajib yang masih kosong (urutan: check_in, check_out, rooms, guests) atau question bila pertanyaan belum jelas.',
        ];
        $tools = [];
        foreach (self::FIELDS as $name => $fields) {
            $tool = ['name' => $name, 'description' => $descriptions[$name]];
            if ($fields !== []) {
                $properties = $fields + (self::OPTIONAL[$name] ?? []);
                $tool['parameters'] = ['type' => 'OBJECT', 'properties' => array_map(fn ($type) => ['type' => $type], $properties), 'required' => array_keys($fields)];
            }
            $tools[] = $tool;
        }

        return $tools;
    }

    /**
     * Menjalankan satu fungsi usulan Gemini. Nama, isian wajib, isian tambahan, dan tipe setiap isian harus sesuai
     * deklarasi; selain itu InvalidArgumentException.
     *
     * @param  array<mixed>  $args  argumen fungsi dari respons Gemini
     */
    public function execute(string $name, array $args): string
    {
        $fields = self::FIELDS[$name] ?? null;
        $allowed = ($fields ?? []) + (self::OPTIONAL[$name] ?? []);
        if ($fields === null || array_diff_key($args, $allowed) || array_diff_key($fields, $args)) {
            throw new InvalidArgumentException;
        }
        foreach (array_intersect_key($allowed, $args) as $key => $type) {
            if ($type === 'INTEGER' ? ! is_int($args[$key]) : ! is_string($args[$key])) {
                throw new InvalidArgumentException;
            }
        }

        return match ($name) {
            'faq' => $this->topics()[self::integer($args, 'topic')]['answer'] ?? throw new InvalidArgumentException,
            'admin' => 'Untuk reservasi atau bantuan langsung, silakan hubungi resepsionis Dominic Hotel.',
            'clarify' => match (self::text($args, 'field')) {
                'check_in' => 'Tanggal berapa Anda ingin check-in?',
                'check_out' => 'Tanggal berapa Anda ingin check-out?',
                'rooms' => 'Berapa kamar yang Anda perlukan?',
                'guests' => 'Berapa orang yang akan menginap?',
                'question' => 'Informasi apa yang Anda perlukan tentang Dominic Hotel?',
                default => throw new InvalidArgumentException,
            },
            'catalog' => $this->catalog(),
            'availability' => $this->availability($args),
            default => throw new InvalidArgumentException,
        };
    }

    /** @param  array<mixed>  $args */
    private static function integer(array $args, string $key): int
    {
        $value = $args[$key] ?? null;

        return is_int($value) ? $value : throw new InvalidArgumentException;
    }

    /** @param  array<mixed>  $args */
    private static function text(array $args, string $key): string
    {
        $value = $args[$key] ?? null;

        return is_string($value) ? $value : throw new InvalidArgumentException;
    }

    private function catalog(): string
    {
        $data = $this->inventory->catalog();
        $lines = [$data['name']];
        if ($data['facilities'] !== []) {
            $lines[] = 'Fasilitas hotel: '.implode(', ', $data['facilities']).'.';
        }
        foreach ($data['rooms'] as $room) {
            $meal = $room['includes_breakfast'] ? 'termasuk sarapan' : 'tanpa sarapan';
            $lines[] = "{$room['name']} — {$room['capacity']} orang, {$meal}.";
        }

        return implode("\n", $lines);
    }

    /** @param  array<mixed>  $args  argumen yang sudah dicocokkan dengan deklarasi availability */
    private function availability(array $args): string
    {
        try {
            $data = $this->inventory->search(
                self::text($args, 'check_in'), self::text($args, 'check_out'), self::integer($args, 'rooms'), self::integer($args, 'guests'),
                array_key_exists('room_id', $args) ? self::integer($args, 'room_id') : null,
                array_key_exists('extra_beds', $args) ? self::integer($args, 'extra_beds') : 0,
            );
        } catch (ValidationException) {
            throw new InvalidArgumentException;
        }
        if ($data['status'] === 'contact_admin') {
            return $data['message'];
        }
        $lines = ["{$data['check_in']} sampai {$data['check_out']} WIB, {$data['rooms']} kamar untuk {$data['guests']} tamu."];
        foreach ($data['variants'] as $room) {
            $price = $room['subtotal_idr'] === null ? '' : ' Rp'.number_format($room['subtotal_idr'], 0, ',', '.').'.';
            $lines[] = $room['name'].' — '.$room['message'].$price;
            if (isset($room['extra_bed'])) {
                $lines[] = match ($room['extra_bed']['status']) {
                    'available' => 'Perkiraan subtotal extra bed Rp'.number_format($room['extra_bed']['subtotal_idr'], 0, ',', '.').'.',
                    'not_allowed' => 'Varian ini tidak menyediakan extra bed.',
                    default => 'Ketersediaan extra bed perlu dikonfirmasi resepsionis.',
                };
            }
        }
        if ($data['variants'] === []) {
            $lines[] = 'Silakan hubungi resepsionis untuk pilihan kamar.';
        }

        return implode("\n", $lines);
    }
}
