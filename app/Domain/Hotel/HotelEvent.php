<?php

declare(strict_types=1);

namespace App\Domain\Hotel;

/**
 * Tindakan super admin pada data hotel yang dicatat di activity_log (log "hotels").
 */
enum HotelEvent: string
{
    case Created = 'created';
    case Updated = 'updated';

    public function description(): string
    {
        return match ($this) {
            self::Created => 'Hotel ditambahkan',
            self::Updated => 'Data hotel diubah',
        };
    }
}
