<?php

declare(strict_types=1);

namespace App\Domain\Member;

/**
 * Alasan ID token Google dari aplikasi mobile tidak bisa dipakai (GoogleIdToken).
 */
enum GoogleIdTokenFailure
{
    /** Tanda tangan, penerima (aud), penerbit, masa berlaku, atau sub tidak sah. */
    case Invalid;
    /** Kunci publik Google tidak bisa diambil. */
    case Unreachable;
    /** Client ID Google belum diatur (MOBILE_GOOGLE_CLIENT_IDS atau GOOGLE_CLIENT_ID). */
    case NotConfigured;
}
