<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Support\PlainText;

/**
 * Dasar setiap langkah impor. Semua penulisan memakai upsert dengan kunci yang tetap
 * (ID lama atau kunci unik), sehingga impor boleh dijalankan berulang tanpa menggandakan baris.
 */
abstract class Importer
{
    private const int CHUNK = 500;

    abstract public function run(ImportContext $context): void;

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  non-empty-list<non-empty-string>  $uniqueBy
     */
    protected function upsert(ImportContext $context, string $table, array $rows, array $uniqueBy = ['id']): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $context->target->table($table)->upsert($chunk, $uniqueBy);
        }

        $context->report->wrote($table, count($rows));
    }

    /**
     * Teks lama yang dirapikan: spasi tepi dibuang; kosong dan "0" menjadi null.
     */
    protected function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' || $value === '0' ? null : $value;
    }

    /**
     * Teks yang ditulis dengan editor sistem lama, misalnya deskripsi kamar: seperti text(), lalu HTML-nya dijadikan teks
     * biasa dengan baris dan paragraf tetap ada (PlainText::fromLegacyHtml), supaya form panel admin tidak menampilkan
     * tag. Teks tanpa tag tidak berubah.
     */
    protected function plainText(mixed $value): ?string
    {
        return PlainText::fromLegacyHtml($this->text($value));
    }

    /**
     * Seperti text(), lalu dipotong sampai panjang kolom tujuan. Pemotongan dicatat di laporan.
     */
    protected function fit(ImportContext $context, string $table, string $column, mixed $value, int $max): ?string
    {
        $value = $this->text($value);

        if ($value !== null && mb_strlen($value) > $max) {
            $context->report->skip($table, "{$column} dipotong menjadi {$max} karakter");

            return mb_substr($value, 0, $max);
        }

        return $value;
    }

    /**
     * Tanggal lama; tanggal kosong atau tidak masuk akal menjadi null.
     */
    protected function date(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = substr((string) $value, 0, 10);

        return $value < '1900-01-01' ? null : $value;
    }

    /**
     * Waktu lama; nilai kosong dan "0000-00-00 00:00:00" menjadi null.
     */
    protected function timestamp(mixed $value): ?string
    {
        return $value === null || (string) $value < '1900-01-01' ? null : (string) $value;
    }

    protected function int(mixed $value): int
    {
        return max(0, (int) round((float) $value));
    }
}
