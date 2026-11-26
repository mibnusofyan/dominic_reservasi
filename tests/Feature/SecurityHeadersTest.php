<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;

/*
 * Header keamanan (middleware SecurityHeaders) di setiap jawaban aplikasi: situs publik, panel admin, halaman galat,
 * endpoint tanpa sesi, dan mode pemeliharaan. HSTS hanya dikirim lewat HTTPS.
 */

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create();
});

/**
 * Memastikan ketiga header yang selalu dikirim ada di jawaban.
 */
function assertSecurityHeaders(TestResponse $response): TestResponse
{
    return $response
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
}

it('mengirim header keamanan di situs publik dan panel admin, tanpa HSTS lewat HTTP', function (): void {
    foreach (['http://dominicgroups.test/', 'http://satu.dominicgroups.test/', 'http://satu.dominicgroups.test/admin/login'] as $url) {
        assertSecurityHeaders($this->get($url)->assertOk())->assertHeaderMissing('Strict-Transport-Security');
    }

    assertSecurityHeaders($this->actingAs(Staff::factory()->create(), 'staff')->get('http://satu.dominicgroups.test/admin'))
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('mengirim HSTS satu tahun lewat HTTPS, tanpa subdomain', function (): void {
    assertSecurityHeaders($this->get('https://satu.dominicgroups.test/')->assertOk())
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('membaca HTTPS dari Cloudflare lewat proxy yang dipercaya, tetapi tidak dari alamat lain', function (): void {
    config(['trustedproxy.proxies' => config('trustedproxy.cloudflare')]);
    $through = fn (string $address): TestResponse => $this
        ->withServerVariables(['REMOTE_ADDR' => $address, 'HTTP_X_FORWARDED_PROTO' => 'https'])
        ->get('http://satu.dominicgroups.test/')
        ->assertOk();

    // Alamat tepi Cloudflare, di dalam rentang 173.245.48.0/20.
    $through('173.245.48.10')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    // Header yang sama langsung dari pengunjung diabaikan.
    $through('198.51.100.7')->assertHeaderMissing('Strict-Transport-Security');
});

it('mengikuti lama HSTS dari pengaturan, dan 0 mematikannya', function (): void {
    config(['site.hsts_max_age' => 86_400]);
    $this->get('https://satu.dominicgroups.test/')->assertHeader('Strict-Transport-Security', 'max-age=86400');

    config(['site.hsts_max_age' => 0]);
    assertSecurityHeaders($this->get('https://satu.dominicgroups.test/'))->assertHeaderMissing('Strict-Transport-Security');
});

it('mengirim header keamanan juga di halaman galat dan jawaban tanpa sesi', function (): void {
    // Alamat yang tidak ada, dan host yang tidak dikenal (hotel tidak pernah ditentukan).
    assertSecurityHeaders($this->get('http://satu.dominicgroups.test/alamat-yang-tidak-ada')->assertNotFound());
    assertSecurityHeaders($this->get('http://lain.dominicgroups.test/')->assertNotFound());

    // Notifikasi Doku tanpa tanda tangan (peringatannya tidak ditulis ke log lokal), dan alamat cek pembayaran lama.
    Log::spy();
    assertSecurityHeaders(postDokuNotification('{}', [])->assertUnauthorized());
    assertSecurityHeaders($this->get('http://satu.dominicgroups.test/cek-payment')->assertStatus(410));
});

it('mengirim header keamanan saat mode pemeliharaan', function (): void {
    // Penanda pemeliharaan disimpan di cache array, bukan di berkas storage/framework/down milik situs lokal.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app()->maintenanceMode()->activate([]);

    assertSecurityHeaders($this->get('https://satu.dominicgroups.test/')->assertServiceUnavailable())
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});
