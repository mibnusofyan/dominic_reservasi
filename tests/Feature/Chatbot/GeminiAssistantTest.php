<?php

declare(strict_types=1);

use App\Domain\WhatsApp\GeminiAssistant;
use App\Domain\WhatsApp\GeminiTools;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\ChatbotInventory;

beforeEach(function (): void {
    ChatbotInventory::seed();
    config(['whatsapp.gemini_key' => 'synthetic-test-key']);
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Jakarta'));
});

function geminiFunction(string $name, array $args): array
{
    return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['functionCall' => ['name' => $name, 'args' => $args]]]]]], 'usageMetadata' => ['totalTokenCount' => 85]];
}

it('memilih FAQ resmi dan melaporkan pemakaian tanpa mengirim metadata WhatsApp', function (): void {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(geminiFunction('faq', ['topic' => 2]))]);
    $result = app(GeminiAssistant::class)->reply(GeminiAssistant::SMOKE);
    expect($result)->toMatchArray(['action' => 'faq', 'status' => 'ok', 'args' => ['topic' => 2], 'requests' => 1, 'tokens' => 85])
        ->and($result['text'])->toContain('resepsionis', '18.00');
    Http::assertSent(fn (Request $r) => $r['contents'] === [['role' => 'user', 'parts' => [['text' => GeminiAssistant::SMOKE]]]]
        && $r->hasHeader('x-goog-api-key', 'synthetic-test-key'));
});

it('menolak argumen tenant, booking, nilai salah, serta topik tak dikenal', function (string $name, array $args): void {
    Http::fake(['*' => Http::response(geminiFunction($name, $args))]);
    expect(app(GeminiAssistant::class)->reply(GeminiAssistant::SMOKE)['status'])->toBe('invalid_call');
})->with([['catalog', ['hotel_id' => 2]], ['create_booking', []], ['faq', ['topic' => '2']], ['faq', ['topic' => 999]]]);

it('mengambil subtotal dari Laravel dan merender extra bed terpisah', function (): void {
    $reply = app(GeminiTools::class)->execute('availability', ['check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'rooms' => 2, 'guests' => 4, 'extra_beds' => 2]);
    expect($reply)->toContain('Rp1.500.000', 'Rp900.000')->not->toContain('660.000');
});

it('menahan masukan berdata pribadi secara lokal', function (): void {
    Http::fake();
    $reply = app(GeminiAssistant::class)->reply('Nomor KTP sintetis 1234567890123456');
    expect($reply['status'])->toBe('private_data')->and($reply['requests'])->toBe(0)->and($reply['trace']['function'])->toBeNull();
    Http::assertNothingSent();
});

it('menangani kuota habis dan gangguan sambungan sekali per pesan', function (): void {
    Http::fake(['*' => Http::sequence()->push([], 429)->pushFailedConnection()]);
    $bot = app(GeminiAssistant::class);
    expect($bot->reply(GeminiAssistant::SMOKE)['status'])->toBe('http_429')
        ->and($bot->reply(GeminiAssistant::SMOKE)['status'])->toBe('connection');
});
