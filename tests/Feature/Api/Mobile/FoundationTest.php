<?php

declare(strict_types=1);

use App\Domain\Member\Member;
use App\Http\Api\Mobile\Support\ApiExceptions;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
 * Fondasi API mobile (docs/mobile/RENCANA-PENGEMBANGAN.md, Inkremen 0): grup middleware "mobile", format jawaban dan
 * galat kontrak, guard token Sanctum "mobile", kunci akses staging, bahasa dari Accept-Language, dan batas permintaan.
 */

beforeEach(function (): void {
    mobileTestRoutes();

    // Seperti aplikasi, setiap request menyebut bahasanya. Tanpa ini, request tes membawa Accept-Language en-us bawaan.
    $this->withHeader('Accept-Language', 'id');
});

it('menjawab status API dan waktu server dalam zona waktu hotel', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));

    $response = $this->getJson('/api/mobile/v1/health')->assertOk()->assertExactJson([
        'data' => ['status' => 'ok', 'version' => 'v1', 'server_time' => '2026-11-30T09:00:00+07:00'],
        'meta' => [],
    ]);

    // meta selalu objek JSON, juga bila kosong.
    expect($response->getContent())->toContain('"meta":{}');
});

it('memberi aturan situs dari pengaturannya, bukan angka yang disalin', function (): void {
    config(['booking.max_nights' => 9, 'booking.max_guests' => 12]);

    $this->getJson('/api/mobile/v1/config')->assertOk()->assertExactJson([
        'data' => [
            'booking' => [
                'max_nights' => 9,
                'max_rooms' => config('booking.max_rooms'),
                'max_guests' => 12,
                'max_extrabeds' => config('booking.max_extrabeds'),
                'max_special_request' => config('booking.max_special_request'),
                'max_review_comment' => config('booking.max_review_comment'),
            ],
            'account' => ['min_password_length' => Member::MIN_PASSWORD_LENGTH],
            'locales' => ['id', 'en'],
            'privacy_policy_url' => 'https://example.test/privacy-policy',
        ],
        'meta' => [],
    ]);
});

it('membentuk alamat absolut dari alamat situs untuk aplikasi', function (): void {
    config(['mobile.site_url' => 'https://dominicgroups.test/']);

    $this->getJson('/api/mobile/v1/config')->assertJsonPath('data.privacy_policy_url', 'https://dominicgroups.test/privacy-policy');
});

it('menjawab semua endpoint dengan 503 bila API dimatikan', function (): void {
    config(['mobile.enabled' => false]);

    foreach (['/api/mobile/v1/health', '/api/mobile/v1/config'] as $path) {
        $this->getJson($path)->assertStatus(503)->assertExactJson([
            'error' => ['code' => 'MOBILE_API_DISABLED', 'message' => 'Layanan aplikasi belum tersedia.'],
        ]);
    }
});

it('meminta kunci akses di luar produksi bila kuncinya diatur', function (): void {
    config(['mobile.access_key' => 'kunci-staging']);

    $this->getJson('/api/mobile/v1/health')->assertForbidden()->assertJsonPath('error.code', 'ACCESS_KEY_INVALID');
    $this->getJson('/api/mobile/v1/health', ['X-Api-Key' => 'kunci-lain'])->assertForbidden()->assertJsonPath('error.code', 'ACCESS_KEY_INVALID');
    $this->getJson('/api/mobile/v1/health', ['X-Api-Key' => 'kunci-staging'])->assertOk();
});

it('tidak memeriksa kunci akses di produksi', function (): void {
    config(['mobile.access_key' => 'kunci-staging']);
    $this->app['env'] = 'production';

    $this->getJson('/api/mobile/v1/health')->assertOk();
});

it('memakai bahasa dari Accept-Language, dengan bahasa situs sebagai bawaan', function (string $header, string $locale): void {
    config(['mobile.enabled' => false]);

    $response = $this->getJson('/api/mobile/v1/health', ['Accept-Language' => $header])
        ->assertStatus(503)
        ->assertHeader('Content-Language', $locale)
        ->assertJsonPath('error.message', $locale === 'en' ? 'The app service is not available yet.' : 'Layanan aplikasi belum tersedia.');

    expect($response->headers->get('Vary'))->toContain('Accept-Language');
})->with([
    'inggris' => ['en', 'en'],
    'inggris dengan wilayah' => ['en-US,en;q=0.9', 'en'],
    'indonesia dengan wilayah' => ['id-ID,id;q=0.9,en;q=0.8', 'id'],
    'tidak didukung, lalu inggris' => ['fr-FR,fr;q=0.9,en;q=0.5', 'en'],
    'tidak didukung' => ['fr', 'id'],
    'kosong' => ['', 'id'],
]);

it('menjawab alamat yang tidak ada dengan galat JSON, juga tanpa header Accept', function (): void {
    foreach (['/api/mobile/v1/tidak-ada', '/api/mobile/v2/health', '/api/mobile'] as $path) {
        $this->get($path)->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['error' => ['code' => 'NOT_FOUND', 'message' => 'Data tidak ditemukan.']]);
    }
});

it('menjawab metode yang salah dengan 405 beserta metode yang benar', function (): void {
    $this->postJson('/api/mobile/v1/health')
        ->assertStatus(405)
        ->assertHeader('Allow', 'GET, HEAD')
        ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');
});

it('mengembalikan galat validasi beserta pesan per isian', function (): void {
    $this->getJson('/api/mobile/v1/__test/stay?check_in=2026-12-04&check_out=2026-12-02')
        ->assertUnprocessable()
        ->assertExactJson(['error' => [
            'code' => 'VALIDATION_FAILED',
            'message' => 'Data belum lengkap atau tidak valid.',
            'fields' => ['check_out' => ['Check-out harus setelah check-in.']],
        ]]);
});

it('hanya mengenali member dari token Bearer yang sah, bukan dari sesi situs', function (): void {
    $member = Member::factory()->create();
    $unauthenticated = ['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Silakan masuk terlebih dahulu.']];

    $this->getJson('/api/mobile/v1/__test/me')->assertUnauthorized()->assertExactJson($unauthenticated);
    $this->getJson('/api/mobile/v1/__test/me', ['Authorization' => 'Bearer 1|bukan-token'])->assertUnauthorized();

    // Member yang masuk di situs tidak ikut dianggap masuk di API (sanctum.guard kosong).
    $this->actingAs($member, 'member')->getJson('/api/mobile/v1/__test/me')->assertUnauthorized();

    $token = $member->createToken('perangkat-uji')->plainTextToken;
    $this->getJson('/api/mobile/v1/__test/me', ['Authorization' => 'Bearer '.$token])
        ->assertOk()
        ->assertExactJson(['data' => ['id' => $member->id], 'meta' => []]);
});

it('menolak token yang kedaluwarsa dan token member yang sudah dihapus', function (): void {
    $member = Member::factory()->create();

    $expired = $member->createToken('perangkat-lama', expiresAt: now()->subMinute())->plainTextToken;
    $this->getJson('/api/mobile/v1/__test/me', ['Authorization' => 'Bearer '.$expired])->assertUnauthorized();

    $token = $member->createToken('perangkat-uji')->plainTextToken;
    $member->delete();
    $this->getJson('/api/mobile/v1/__test/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
});

it('tidak membuka sesi dan tidak mengirim cookie', function (): void {
    $response = $this->getJson('/api/mobile/v1/health')->assertOk();

    expect($response->headers->getCookies())->toBe([]);
});

it('menyembunyikan rincian galat server tetapi tetap mencatatnya', function (): void {
    Exceptions::fake();

    $response = $this->getJson('/api/mobile/v1/__test/boom')
        ->assertServerError()
        ->assertExactJson(['error' => ['code' => 'SERVER_ERROR', 'message' => 'Terjadi kesalahan di server.']]);

    expect($response->getContent())->not->toContain('Rincian internal');
    Exceptions::assertReported(RuntimeException::class);
});

it('tidak mencatat galat API yang memang diharapkan', function (): void {
    Exceptions::fake();
    config(['mobile.enabled' => false]);

    $this->getJson('/api/mobile/v1/health')->assertStatus(503);

    Exceptions::assertNothingReported();
});

it('membatasi permintaan per IP dan memberi tahu kapan boleh mencoba lagi', function (): void {
    $limit = RateLimiter::limiter('mobile-read')(Request::create('/api/mobile/v1/health', server: ['REMOTE_ADDR' => '10.1.2.3']));
    expect($limit)->toBeInstanceOf(Limit::class)
        ->and($limit->maxAttempts)->toBe(120)
        ->and($limit->key)->toBe('10.1.2.3');

    RateLimiter::for('mobile-read', static fn (Request $request): Limit => Limit::perMinute(1)->by((string) $request->ip()));

    $this->getJson('/api/mobile/v1/health')->assertOk();
    $this->getJson('/api/mobile/v1/health')
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('error.code', 'RATE_LIMITED');
});

it('memetakan galat HTTP lain ke kode kontrak', function (): void {
    $cases = [
        [new HttpException(503), 503, 'SERVICE_UNAVAILABLE'],
        [new AccessDeniedHttpException, 403, 'FORBIDDEN'],
        [new HttpException(418), 418, 'BAD_REQUEST'],
        [new HttpException(502), 500, 'SERVER_ERROR'],
    ];
    foreach ($cases as [$exception, $status, $code]) {
        $response = ApiExceptions::render($exception);

        expect($response?->getStatusCode())->toBe($status)
            ->and($response?->getData(true)['error']['code'] ?? null)->toBe($code);
    }
});

it('tidak mengubah jawaban galat di luar API mobile', function (): void {
    $this->getJson('/tidak-ada')->assertNotFound()->assertJsonStructure(['message'])->assertJsonMissingPath('error');

    expect($this->get('/tidak-ada')->assertNotFound()->headers->get('Content-Type'))->toStartWith('text/html');
});
