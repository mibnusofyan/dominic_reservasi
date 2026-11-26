<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

/**
 * Hasil mencoba kredensial Doku sebelum disimpan (DokuCredentialCheck).
 */
enum DokuCredentialVerdict
{
    case Accepted;
    case UnknownClient;
    case WrongSecret;
    case Unreachable;
    case Unexpected;
    case ProductionHostRefused;

    /**
     * Isian yang salah, untuk menaruh pesannya di formulir; kosong bila masalahnya bukan pada satu isian.
     */
    public function field(): ?string
    {
        return match ($this) {
            self::UnknownClient => 'client_id',
            self::WrongSecret => 'secret_key',
            default => null,
        };
    }

    /**
     * Pesan untuk panel admin, yang hanya berbahasa Indonesia.
     */
    public function message(): string
    {
        return match ($this) {
            self::Accepted => 'Kredensial diterima Doku.',
            self::UnknownClient => 'Doku tidak mengenal Client ID ini. Periksa lagi di Back Office Doku.',
            self::WrongSecret => 'Doku menolak secret key ini untuk Client ID tersebut.',
            self::Unreachable => 'Doku tidak bisa dihubungi, jadi kredensial belum disimpan. Coba lagi beberapa saat lagi.',
            self::Unexpected => 'Jawaban Doku tidak dikenali, jadi kredensial belum disimpan. Coba lagi nanti.',
            self::ProductionHostRefused => 'Di luar produksi, kredensial tidak dicoba ke API Doku produksi. Isi DOKU_BASE_URL dengan alamat sandbox.',
        };
    }
}
