<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Hasil satu giliran percakapan: keadaan berikutnya, teks balasan, dan tindakan yang dipilih mesin, misalnya menu,
 * search, admin (tautan admin ditawarkan) atau gemini_faq. Tindakan dicatat untuk evaluasi, bukan untuk tamu.
 *
 * Jejak Gemini hanya ada bila giliran ini meminta Gemini atau menahan teks karena data pribadi.
 *
 * @phpstan-import-type Trace from GeminiAssistant
 */
final readonly class ChatTurn
{
    /** @param Trace|null $trace */
    public function __construct(public ChatState $state, public string $text, public string $action, public ?array $trace = null) {}

    /** Giliran yang sama dengan keadaan lain. */
    public function withState(ChatState $state): self
    {
        return new self($state, $this->text, $this->action, $this->trace);
    }
}
