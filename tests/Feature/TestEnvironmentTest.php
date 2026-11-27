<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\NullHandler;

/*
 * Lingkungan tes (phpunit.xml). Log tes dibuang, supaya peringatan dari tes, misalnya notifikasi Doku untuk tagihan
 * yang tidak dikenal, tidak bercampur dengan log pengembangan di storage/logs. Tes yang memeriksa log memakai
 * Log::spy().
 */

it('membuang log saat tes, tanpa menulis ke storage/logs', function (): void {
    // Penanda unik, supaya tulisan server lokal yang kebetulan berjalan bersamaan tidak membuat tes ini gagal.
    $marker = 'penanda-log-uji-'.Str::random(16);
    $start = time();

    Log::warning($marker);
    Log::error($marker);

    clearstatcache();
    $written = array_filter(glob(storage_path('logs/*.log')) ?: [], fn (string $path): bool => filemtime($path) >= $start);

    // env() mengubah nilai "null" di phpunit.xml menjadi null; tanpa channel bawaan, LogManager memakai channel null
    // selama tes berjalan.
    expect(config('logging.default'))->toBeNull()
        ->and(array_map(fn (object $handler): string => $handler::class, Log::driver()->getLogger()->getHandlers()))
        ->toBe([NullHandler::class]);

    foreach ($written as $path) {
        expect((string) file_get_contents($path))->not->toContain($marker);
    }
});
