<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Tests\Support\MobileCatalog;

/*
 * Tes kontrak API mobile (docs/mobile/KONTRAK-API.md §1.6): jawaban setiap endpoint dengan data tes harus sama persis
 * dengan contoh di tests/Fixtures/api/mobile/v1/. Aplikasi Flutter mendekode berkas yang sama (test/fixtures/api/,
 * disalin dengan tool/sync_contract_fixtures.ps1 di repo aplikasi). Waktu dibekukan supaya waktu server di contoh tetap,
 * dan katalognya data tetap dari MobileCatalog.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    mobileTestRoutes();
    MobileCatalog::seed();

    // Contoh ditulis dalam bahasa bawaan aplikasi; request tes tanpa header ini membawa Accept-Language en-us.
    $this->withHeader('Accept-Language', 'id');
});

it('sama dengan contoh kontrak', function (string $name, string $path, int $status, array $config = [], array $headers = []): void {
    config($config);

    // Alamat lengkap, supaya alamat situs hotel di contoh (skema dan port request) tidak bergantung pada APP_URL di .env.
    assertMobileContract($this->getJson('http://localhost'.$path, $headers)->assertStatus($status), $name);
})->with([
    'health' => ['health', '/api/mobile/v1/health', 200],
    'config' => ['config', '/api/mobile/v1/config', 200],
    'error-validation' => ['error-validation', '/api/mobile/v1/__test/stay?check_in=2026-12-04&check_out=2026-12-02', 422],
    'error-not-found' => ['error-not-found', '/api/mobile/v1/tidak-ada', 404],
    'error-unauthenticated' => ['error-unauthenticated', '/api/mobile/v1/__test/me', 401],
    'error-api-disabled' => ['error-api-disabled', '/api/mobile/v1/health', 503, ['mobile.enabled' => false]],
    'error-access-key-invalid' => ['error-access-key-invalid', '/api/mobile/v1/health', 403, ['mobile.access_key' => 'kunci-staging']],

    // Inkremen 1: katalog.
    'hotels' => ['hotels', '/api/mobile/v1/hotels', 200],
    'hotel' => ['hotel', '/api/mobile/v1/hotels/1', 200],
    'gallery' => ['gallery', '/api/mobile/v1/hotels/1/gallery', 200],
    'reviews' => ['reviews', '/api/mobile/v1/hotels/1/reviews', 200],
    'extrabed' => ['extrabed', '/api/mobile/v1/hotels/1/extrabed?check_in=2026-12-04&check_out=2026-12-06', 200],
    'rooms' => ['rooms', '/api/mobile/v1/rooms?hotel_id=1', 200],
    'room' => ['room', '/api/mobile/v1/rooms/11', 200],
    'availability' => ['availability', '/api/mobile/v1/availability?hotel_id=1&check_in=2026-12-04&check_out=2026-12-06&rooms=1&guests=2', 200],
    'packages' => ['packages', '/api/mobile/v1/packages?hotel_id=1', 200],
    'package' => ['package', '/api/mobile/v1/packages/301', 200],
    'promos' => ['promos', '/api/mobile/v1/promos', 200],
    'promo' => ['promo', '/api/mobile/v1/promos/401', 200],
    'events' => ['events', '/api/mobile/v1/events', 200],
    'event' => ['event', '/api/mobile/v1/events/501', 200],
    'error-validation-availability' => ['error-validation-availability', '/api/mobile/v1/availability?check_in=2026-11-29&check_out=2026-12-09&rooms=6&guests=2', 422],
]);
