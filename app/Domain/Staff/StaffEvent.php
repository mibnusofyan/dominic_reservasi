<?php

declare(strict_types=1);

namespace App\Domain\Staff;

/**
 * Tindakan super admin pada akun staf yang dicatat di activity_log (log "staff").
 */
enum StaffEvent: string
{
    case Created = 'created';
    case Updated = 'updated';
    case PasswordLinkSent = 'password_link_sent';

    public function description(): string
    {
        return match ($this) {
            self::Created => 'Akun staf dibuat',
            self::Updated => 'Data akun diubah',
            self::PasswordLinkSent => 'Tautan untuk mengatur password dikirim',
        };
    }
}
