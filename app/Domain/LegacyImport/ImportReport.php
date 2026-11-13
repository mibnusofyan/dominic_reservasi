<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * Catatan satu kali impor: baris dibaca, ditulis, dan dilewati per tabel beserta alasannya,
 * serta hasil perbandingan data lama dengan data baru.
 *
 * Laporan hanya memuat jumlah dan ID baris. Nama, email, dan telepon tidak pernah dicatat.
 */
final class ImportReport
{
    /** @var array<string, array{read: int, written: int, skipped: array<string, int>}> */
    private array $tables = [];

    /** @var array<string, list<int|string>> */
    private array $lists = [];

    /** @var list<array{name: string, legacy: int|string, new: int|string, ok: bool}> */
    private array $checks = [];

    public function read(string $table, int $rows): void
    {
        $this->table($table);
        $this->tables[$table]['read'] += $rows;
    }

    public function wrote(string $table, int $rows): void
    {
        $this->table($table);
        $this->tables[$table]['written'] += $rows;
    }

    /**
     * Mencatat baris yang tidak diimpor, atau diimpor dengan penyesuaian, beserta alasannya.
     */
    public function skip(string $table, string $reason, int $rows = 1): void
    {
        if ($rows === 0) {
            return;
        }

        $this->table($table);
        $this->tables[$table]['skipped'][$reason] = ($this->tables[$table]['skipped'][$reason] ?? 0) + $rows;
    }

    /**
     * Menambahkan ID ke sebuah daftar, misalnya ID member yang digabung.
     */
    public function listed(string $list, int|string $id): void
    {
        $this->lists[$list][] = $id;
    }

    /**
     * Membandingkan satu angka dari data lama dengan angka yang sama dari data baru.
     */
    public function check(string $name, int|string $legacy, int|string $new): void
    {
        $this->checks[] = ['name' => $name, 'legacy' => $legacy, 'new' => $new, 'ok' => (string) $legacy === (string) $new];
    }

    /**
     * Impor lolos bila semua perbandingan cocok.
     */
    public function passed(): bool
    {
        foreach ($this->checks as $check) {
            if (! $check['ok']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array{read: int, written: int, skipped: array<string, int>}>
     */
    public function tables(): array
    {
        return $this->tables;
    }

    /**
     * @return list<array{name: string, legacy: int|string, new: int|string, ok: bool}>
     */
    public function checks(): array
    {
        return $this->checks;
    }

    /**
     * @return array<string, list<int|string>>
     */
    public function lists(): array
    {
        return $this->lists;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'passed' => $this->passed(),
            'tables' => $this->tables,
            'checks' => $this->checks,
            'lists' => $this->lists,
        ];
    }

    private function table(string $table): void
    {
        $this->tables[$table] ??= ['read' => 0, 'written' => 0, 'skipped' => []];
    }
}
