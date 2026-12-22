<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Keadaan satu percakapan: tahap dialog dan isian yang sudah diketahui.
 *
 * Isian hanya memuat data pencarian (check_in, check_out, nights, rooms, guests, extra_beds), pilihan kamar (choice_id,
 * choice_name), isian yang sedang ditanyakan (ask), dan ID kamar untuk nomor yang terakhir ditampilkan (options).
 *
 * Riwayat memuat beberapa giliran terakhir sebagai konteks Gemini. Teks tamu di riwayat sudah melewati penyaring data
 * pribadi, dan riwayat hanya disimpan terenkripsi.
 *
 * @phpstan-type Turn array{role: 'tamu'|'bot', text: string}
 */
final readonly class ChatState
{
    public const array STAGES = ['menu', 'info', 'rooms', 'collect', 'confirm', 'results'];

    /** Jumlah giliran (pesan tamu dan balasan bot) yang disimpan sebagai konteks. */
    public const int HISTORY_TURNS = 3;

    /** Panjang maksimum satu teks di riwayat. */
    public const int HISTORY_TEXT = 300;

    /**
     * @param  array<string, mixed>  $slots
     * @param  list<Turn>  $history
     */
    public function __construct(public string $stage = 'menu', public array $slots = [], public array $history = []) {}

    /** Keadaan dari database; tahap yang tidak dikenal kembali ke menu dan entri riwayat yang rusak diabaikan. */
    public static function restore(?string $stage, mixed $slots, mixed $history = null): self
    {
        $turns = [];
        foreach (is_array($history) ? $history : [] as $turn) {
            if (is_array($turn) && in_array($turn['role'] ?? null, ['tamu', 'bot'], true) && is_string($turn['text'] ?? null)) {
                $turns[] = ['role' => $turn['role'], 'text' => $turn['text']];
            }
        }

        return new self(in_array($stage, self::STAGES, true) ? $stage : 'menu', is_array($slots) ? $slots : [], $turns);
    }

    /** Keadaan dengan satu giliran tambahan di riwayat; hanya giliran terakhir yang disimpan. */
    public function remember(string $guest, string $bot): self
    {
        $history = [...$this->history,
            ['role' => 'tamu', 'text' => mb_strimwidth($guest, 0, self::HISTORY_TEXT, '…')],
            ['role' => 'bot', 'text' => mb_strimwidth($bot, 0, self::HISTORY_TEXT, '…')],
        ];

        return new self($this->stage, $this->slots, array_slice($history, -2 * self::HISTORY_TURNS));
    }

    /**
     * Keadaan baru pada tahap tertentu. Isian bernilai null dihapus.
     *
     * @param  array<string, mixed>  $changes
     */
    public function with(string $stage, array $changes = []): self
    {
        return new self($stage, array_filter(array_merge($this->slots, $changes), static fn (mixed $value): bool => $value !== null), $this->history);
    }

    public function text(string $key): ?string
    {
        $value = $this->slots[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function number(string $key): ?int
    {
        $value = $this->slots[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    /** @return list<int> ID kamar sesuai nomor yang terakhir ditampilkan, mulai dari nomor 1. */
    public function options(): array
    {
        $options = $this->slots['options'] ?? [];

        return is_array($options) ? array_values(array_filter($options, 'is_int')) : [];
    }
}
