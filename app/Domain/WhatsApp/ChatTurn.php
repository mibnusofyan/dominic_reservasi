<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Hasil satu giliran percakapan: keadaan berikutnya, teks balasan, dan tindakan yang dipilih mesin, misalnya menu,
 * search, admin (tautan admin ditawarkan) atau gemini_faq. Tindakan dicatat untuk evaluasi, bukan untuk tamu.
 */
final readonly class ChatTurn
{
    public function __construct(public ChatState $state, public string $text, public string $action) {}
}
