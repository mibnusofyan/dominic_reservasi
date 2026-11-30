<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;

/*
 * Tes kontrak API mobile (docs/mobile/KONTRAK-API.md §1.6): jawaban setiap endpoint dengan data tes harus sama persis
 * dengan contoh di tests/Fixtures/api/mobile/v1/. Aplikasi Flutter mendekode berkas yang sama (test/fixtures/api/,
 * disalin dengan tool/sync_contract_fixtures.ps1 di repo aplikasi). Waktu dibekukan supaya waktu server di contoh tetap.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    mobileTestRoutes();

    // Contoh ditulis dalam bahasa bawaan aplikasi; request tes tanpa header ini membawa Accept-Language en-us.
    $this->withHeader('Accept-Language', 'id');
});

it('sama dengan contoh kontrak', function (string $name, string $path, int $status, array $config = [], array $headers = []): void {
    config($config);

    assertMobileContract($this->getJson($path, $headers)->assertStatus($status), $name);
})->with([
    'health' => ['health', '/api/mobile/v1/health', 200],
    'config' => ['config', '/api/mobile/v1/config', 200],
    'error-validation' => ['error-validation', '/api/mobile/v1/__test/stay?check_in=2026-12-04&check_out=2026-12-02', 422],
    'error-not-found' => ['error-not-found', '/api/mobile/v1/tidak-ada', 404],
    'error-unauthenticated' => ['error-unauthenticated', '/api/mobile/v1/__test/me', 401],
    'error-api-disabled' => ['error-api-disabled', '/api/mobile/v1/health', 503, ['mobile.enabled' => false]],
    'error-access-key-invalid' => ['error-access-key-invalid', '/api/mobile/v1/health', 403, ['mobile.access_key' => 'kunci-staging']],
]);
