<?php

declare(strict_types=1);

namespace App\Support;

enum TurnstileResult
{
    /** Cloudflare menyatakan token sah. */
    case Passed;

    /** Token tidak sah, kedaluwarsa, atau sudah dipakai. */
    case Failed;

    /** Pemeriksaan tidak bisa dilakukan: kunci rahasia belum diatur atau Cloudflare tidak bisa dihubungi. */
    case Unavailable;
}
