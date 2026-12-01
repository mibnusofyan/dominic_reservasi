<?php

declare(strict_types=1);

namespace App\Domain\Member;

/**
 * Alasan kode email ditolak (MemberAuthCodes::consume).
 */
enum AuthCodeFailure
{
    /** Kode salah; percobaan masih tersisa. */
    case Invalid;
    /** Tidak ada kode yang berlaku: kedaluwarsa, sudah dipakai, percobaan habis, digantikan, atau tidak pernah diminta. */
    case Expired;
}
