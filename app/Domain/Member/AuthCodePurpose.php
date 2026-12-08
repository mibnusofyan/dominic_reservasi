<?php

declare(strict_types=1);

namespace App\Domain\Member;

/**
 * Tujuan kode email aplikasi mobile. Kode satu tujuan tidak berlaku untuk tujuan lain.
 */
enum AuthCodePurpose: string
{
    /** Membuktikan email saat mendaftar (keputusan M-05). */
    case Register = 'register';
    /** Mengatur password baru lewat lupa password (keputusan M-06). */
    case ResetPassword = 'reset_password';
    /** Memverifikasi email member yang sudah masuk, misalnya yang mendaftar di situs. */
    case VerifyEmail = 'verify_email';
    /** Menghapus akun: di aplikasi untuk akun tanpa password, dan di halaman web hapus akun (keputusan M-11). */
    case DeleteAccount = 'delete_account';
}
