<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Untuk model yang menyimpan teks dua bahasa sebagai JSON per kolom: {"id": "...", "en": "..."}.
 */
trait Translatable
{
    /**
     * Teks sebuah kolom dalam bahasa yang sedang dipakai. Bila terjemahannya tidak ada,
     * dipakai bahasa bawaan, lalu bahasa apa pun yang tersedia.
     */
    public function translated(string $attribute): ?string
    {
        $values = $this->getAttribute($attribute);

        if (! is_array($values)) {
            return null;
        }

        foreach ([app()->getLocale(), (string) config('app.fallback_locale')] as $locale) {
            if (is_string($values[$locale] ?? null) && $values[$locale] !== '') {
                return $values[$locale];
            }
        }

        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
