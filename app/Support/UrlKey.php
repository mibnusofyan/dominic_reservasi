<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Kunci alamat berbentuk "{id}-{slug}", misalnya /rooms/15-deluxe-double.
 *
 * Yang menentukan baris hanya ID-nya. Slug dibuat dari nama saat ini, jadi alamat dengan slug lama
 * (nama sudah diganti) tetap bekerja dan dialihkan ke alamat yang benar.
 */
final class UrlKey
{
    /** Pola untuk parameter route. */
    public const string PATTERN = '[0-9]+(?:-[a-z0-9-]+)?';

    public static function make(int $id, string $label): string
    {
        $slug = Str::slug($label);

        return $slug === '' ? (string) $id : $id.'-'.$slug;
    }

    public static function id(string $key): int
    {
        return (int) $key;
    }
}
