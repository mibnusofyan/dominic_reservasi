<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Pembanding sederhana untuk evaluasi Gemini: prioritas reservasi, kemudian kata ketersediaan, kemudian kecocokan
 * kata terbanyak pada judul FAQ; tanpa kecocokan menjadi clarify.
 */
final class KeywordBaseline
{
    private const array STOPWORDS = ['dan', 'di', 'ke', 'atau', 'yang', 'untuk'];

    public function __construct(private GeminiTools $tools) {}

    /** @return array{action: string, args: array<string, int>} */
    public function predict(string $question): array
    {
        $question = mb_strtolower($question);
        if (preg_match('/\b(admin|reservasi|pesan kamar|booking)\b/u', $question)) {
            return ['action' => 'admin', 'args' => []];
        }
        if (preg_match('/\b(tersedia|stok|ketersediaan|harga kamar)\b/u', $question)) {
            return ['action' => 'availability', 'args' => []];
        }
        // preg_split mengembalikan false bila teks bukan UTF-8 yang sah; teks seperti itu tidak cocok dengan topik mana pun.
        $words = preg_split('/[^\pL\pN-]+/u', $question, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $best = 0;
        $match = ['action' => 'clarify', 'args' => []];
        foreach ($this->tools->topics() as $id => $topic) {
            $keywords = preg_split('/[^\pL\pN-]+/u', mb_strtolower($topic['question']), flags: PREG_SPLIT_NO_EMPTY) ?: [];
            $score = count(array_intersect(array_unique($words), array_diff($keywords, self::STOPWORDS)));
            if ($score > $best) {
                $best = $score;
                $match = ['action' => 'faq', 'args' => ['topic' => $id]];
            }
        }

        return $match;
    }
}
