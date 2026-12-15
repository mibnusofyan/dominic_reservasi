<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Illuminate\Database\Eloquent\Model;

/**
 * Jejak satu panggilan Gemini, atau satu teks yang ditahan penyaring data pribadi, untuk pesan WhatsApp pemicunya.
 * Tabel ini tidak memuat teks tamu maupun balasan.
 *
 * @phpstan-import-type Trace from GeminiAssistant
 *
 * @property int $id
 * @property int $message_id
 * @property string $model
 * @property string|null $model_version
 * @property string $prompt
 * @property string $tools
 * @property string $status
 * @property string|null $function
 * @property array<string, mixed>|null $args
 * @property int $requests
 * @property int $prompt_tokens
 * @property int $output_tokens
 * @property int $total_tokens
 * @property int $elapsed_ms
 */
final class WhatsAppGeminiCall extends Model
{
    protected $table = 'whatsapp_gemini_calls';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['args' => 'array'];
    }

    /** @param Trace $trace */
    public static function record(int $messageId, array $trace): void
    {
        self::query()->updateOrCreate(['message_id' => $messageId], [...$trace, 'args' => $trace['args'] === [] ? null : $trace['args']]);
    }
}
