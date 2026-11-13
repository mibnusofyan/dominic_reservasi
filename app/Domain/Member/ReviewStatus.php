<?php

declare(strict_types=1);

namespace App\Domain\Member;

/**
 * Status moderasi ulasan.
 */
enum ReviewStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Hidden = 'hidden';
}
