<?php

declare(strict_types=1);

namespace App\Domain\Member;

/**
 * Alasan login Google tidak berhasil; nilainya kunci pesan di lang/{id,en}/site.php (site.google.*).
 */
enum GoogleSignInFailure: string
{
    /** Google tidak mengembalikan akun yang bisa dipakai, atau state OAuth tidak cocok. */
    case Failed = 'failed';

    /** Pengunjung membatalkan di halaman Google. */
    case Cancelled = 'cancelled';

    /** Email akun Google belum diverifikasi Google, jadi tidak bisa dipakai untuk mencocokkan atau membuat akun. */
    case Unverified = 'unverified';

    /** Akun member yang cocok sudah dihapus. */
    case Unavailable = 'unavailable';
}
