<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Keadaan satu percakapan: tahap dialog dan isian yang sudah diketahui.
 *
 * Isian hanya memuat data pencarian (check_in, check_out, nights, rooms, guests), pilihan kamar (choice_id,
 * choice_name), isian yang sedang ditanyakan (ask), dan ID kamar untuk nomor yang terakhir ditampilkan (options).
 * Teks tamu tidak pernah menjadi bagian keadaan.
 */
final readonly class ChatState
{
    public const array STAGES = ['menu', 'info', 'rooms', 'collect', 'confirm', 'results'];

    /** @param array<string, mixed> $slots */
    public function __construct(public string $stage = 'menu', public array $slots = []) {}

    /** Keadaan dari database; tahap yang tidak dikenal kembali ke menu. */
    public static function restore(?string $stage, mixed $slots): self
    {
        return new self(in_array($stage, self::STAGES, true) ? $stage : 'menu', is_array($slots) ? $slots : []);
    }

    /**
     * Keadaan baru pada tahap tertentu. Isian bernilai null dihapus.
     *
     * @param  array<string, mixed>  $changes
     */
    public function with(string $stage, array $changes = []): self
    {
        return new self($stage, array_filter(array_merge($this->slots, $changes), static fn (mixed $value): bool => $value !== null));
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
