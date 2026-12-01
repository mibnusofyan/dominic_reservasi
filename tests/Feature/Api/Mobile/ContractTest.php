<?php

declare(strict_types=1);

use App\Domain\Catalog\Room;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Domain\Promotion\LoyaltyTier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\MobileAccount;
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

/**
 * @param  array<string, mixed>  $overrides
 */
function contractRegister(array $overrides = []): TestResponse
{
    return test()->postJson('http://localhost/api/mobile/v1/auth/register', [
        'first_name' => 'Sari',
        'last_name' => 'Lestari',
        'email' => 'sari@example.test',
        'phone' => '081298765432',
        'country_id' => 100,
        'password' => 'password-sari-1',
        'password_confirmation' => 'password-sari-1',
        'privacy' => true,
        'accepts_marketing' => false,
        ...$overrides,
    ]);
}

// Inkremen 2: akun. Member contoh dari MobileAccount; email kode tidak benar-benar dikirim.
it('sama dengan contoh kontrak akun', function (string $name, Closure $request, int $status): void {
    Notification::fake();
    MobileAccount::countries();

    assertMobileContract($request()->assertStatus($status), $name);
})->with([
    'auth-session' => ['auth-session', function (): TestResponse {
        MobileAccount::member();

        return test()->postJson('http://localhost/api/mobile/v1/auth/login', [
            'email' => MobileAccount::EMAIL,
            'password' => MobileAccount::PASSWORD,
            'device_id' => MobileAccount::DEVICE,
        ]);
    }, 200],
    'pending-code' => ['pending-code', fn (): TestResponse => contractRegister(), 202],
    'me' => ['me', fn (): TestResponse => test()->withToken(MobileAccount::token(MobileAccount::member()))
        ->getJson('http://localhost/api/mobile/v1/me'), 200],
    'countries' => ['countries', fn (): TestResponse => test()->getJson('http://localhost/api/mobile/v1/countries'), 200],
    'loyalty' => ['loyalty', function (): TestResponse {
        $member = MobileAccount::member();
        LoyaltyTier::query()->create(['min_paid_stays' => 3, 'discount_percent' => 5, 'max_discount' => null, 'is_active' => true]);
        LoyaltyTier::query()->create(['min_paid_stays' => 5, 'discount_percent' => 10, 'max_discount' => 500_000, 'is_active' => true]);
        pastPaidStays($member, Room::query()->findOrFail(11), 3);

        return test()->withToken(MobileAccount::token($member))->getJson('http://localhost/api/mobile/v1/me/loyalty');
    }, 200],
    'error-invalid-credentials' => ['error-invalid-credentials', function (): TestResponse {
        MobileAccount::member();

        return test()->postJson('http://localhost/api/mobile/v1/auth/login', [
            'email' => MobileAccount::EMAIL,
            'password' => 'password-salah',
            'device_id' => MobileAccount::DEVICE,
        ]);
    }, 401],
    'error-code-invalid' => ['error-code-invalid', function (): TestResponse {
        contractRegister()->assertStatus(202);
        $member = Member::query()->where('email', 'sari@example.test')->sole();
        $code = MobileAccount::sentCode($member, AuthCodePurpose::Register);

        return test()->postJson('http://localhost/api/mobile/v1/auth/register/verify', [
            'email' => 'sari@example.test',
            'code' => MobileAccount::wrongCode($code),
            'device_id' => MobileAccount::DEVICE,
        ]);
    }, 422],
    'error-code-expired' => ['error-code-expired', fn (): TestResponse => test()->postJson('http://localhost/api/mobile/v1/auth/register/verify', [
        'email' => 'sari@example.test',
        'code' => '123456',
        'device_id' => MobileAccount::DEVICE,
    ]), 422],
    'error-rate-limited' => ['error-rate-limited', function (): TestResponse {
        contractRegister()->assertStatus(202);

        return contractRegister();
    }, 429],
    'error-validation-register' => ['error-validation-register', fn (): TestResponse => contractRegister([
        'first_name' => '',
        'email' => 'bukan-email',
        'phone' => '0812',
        'country_id' => 999,
        'password' => 'pendek',
        'password_confirmation' => 'lain',
        'privacy' => false,
    ]), 422],
]);
