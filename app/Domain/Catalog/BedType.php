<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * Jenis tempat tidur kamar.
 */
enum BedType: string
{
    case Double = 'double';
    case Twin = 'twin';

    /** Hanya muncul di booking lama; tidak ditawarkan untuk kamar baru. */
    case Single = 'single';
}
