<?php

declare(strict_types=1);

namespace App\Domain\Member;

/**
 * Tindakan staf pada akun member yang dicatat di activity_log (log "members").
 */
enum MemberEvent: string
{
    case Created = 'created';
    case PasswordLinkSent = 'password_link_sent';

    public function description(): string
    {
        return match ($this) {
            self::Created => 'Member ditambahkan; tautan untuk membuat password dikirim',
            self::PasswordLinkSent => 'Tautan untuk mengatur password dikirim',
        };
    }
}
