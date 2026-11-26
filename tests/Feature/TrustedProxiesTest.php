<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\IpUtils;

/*
 * Proxy yang dipercaya (config/trustedproxy.php). Di belakang Cloudflare, IP pengunjung dan skemanya dibaca dari header
 * yang dikirim Cloudflare; header yang sama dari alamat lain, dan X-Forwarded-Host dari mana pun, diabaikan.
 */

/** Alamat tepi Cloudflare, di dalam rentang 173.245.48.0/20. */
const CLOUDFLARE_EDGE = '173.245.48.10';

beforeEach(function (): void {
    Route::get('_uji-proxy', fn (Request $request): array => [
        'ip' => $request->ip(),
        'secure' => $request->isSecure(),
        'host' => $request->getHost(),
        'url' => url('/halaman'),
    ]);
});

/**
 * Apa yang dilihat aplikasi dari request yang datang dari alamat tertentu dengan header proxy.
 *
 * @param  array<string, string>  $headers
 * @return array<string, mixed>
 */
function seenThroughProxy(string $remoteAddress, array $headers = []): array
{
    $server = ['REMOTE_ADDR' => $remoteAddress];

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return (array) test()->call('GET', 'http://localhost/_uji-proxy', [], [], [], $server)->assertOk()->json();
}

/**
 * Daftar proxy dari config/trustedproxy.php untuk nilai TRUSTED_PROXIES tertentu.
 *
 * @return list<string>|null
 */
function trustedProxiesFor(string $setting): ?array
{
    $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = $setting;
    putenv('TRUSTED_PROXIES='.$setting);

    try {
        return (require base_path('config/trustedproxy.php'))['proxies'];
    } finally {
        // Kembali ke nilai dari phpunit.xml.
        $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = '';
        putenv('TRUSTED_PROXIES=');
    }
}

it('membaca daftar proxy dari TRUSTED_PROXIES', function (): void {
    $cloudflare = config('trustedproxy.cloudflare');

    expect(trustedProxiesFor(''))->toBeNull()
        ->and(trustedProxiesFor(' , '))->toBeNull()
        ->and(trustedProxiesFor('cloudflare'))->toBe($cloudflare)
        ->and(trustedProxiesFor('cloudflare, 10.0.0.0/8'))->toBe([...$cloudflare, '10.0.0.0/8'])
        ->and(trustedProxiesFor(' 192.0.2.10 ,, 198.51.100.0/24 '))->toBe(['192.0.2.10', '198.51.100.0/24'])
        // Di tes, nilainya kosong: tidak ada proxy yang dipercaya.
        ->and(config('trustedproxy.proxies'))->toBeNull();
});

it('menyimpan rentang IP Cloudflare yang sah', function (): void {
    $ranges = config('trustedproxy.cloudflare');

    expect($ranges)->toHaveCount(22);

    foreach ($ranges as $range) {
        [$address, $bits] = explode('/', $range);
        $isV4 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        $isV6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

        expect($isV4 || $isV6)->toBeTrue($range)
            ->and((int) $bits)->toBeGreaterThanOrEqual(8)->toBeLessThanOrEqual($isV4 ? 32 : 128);
    }

    expect(IpUtils::checkIp(CLOUDFLARE_EDGE, $ranges))->toBeTrue()
        ->and(IpUtils::checkIp('2606:4700::1', $ranges))->toBeTrue()
        ->and(IpUtils::checkIp('198.51.100.7', $ranges))->toBeFalse();
});

it('tidak memercayai header proxy tanpa TRUSTED_PROXIES', function (): void {
    expect(seenThroughProxy(CLOUDFLARE_EDGE, ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https']))
        ->toBe(['ip' => CLOUDFLARE_EDGE, 'secure' => false, 'host' => 'localhost', 'url' => 'http://localhost/halaman']);
});

it('membaca IP pengunjung dan skema dari Cloudflare, tetapi tidak dari alamat lain', function (): void {
    config(['trustedproxy.proxies' => config('trustedproxy.cloudflare')]);
    $headers = ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'];

    expect(seenThroughProxy(CLOUDFLARE_EDGE, $headers))
        ->toBe(['ip' => '203.0.113.9', 'secure' => true, 'host' => 'localhost', 'url' => 'https://localhost/halaman'])
        ->and(seenThroughProxy('2606:4700::1', $headers)['ip'])->toBe('203.0.113.9')
        // Header yang sama langsung dari pengunjung diabaikan.
        ->and(seenThroughProxy('198.51.100.7', $headers))
        ->toBe(['ip' => '198.51.100.7', 'secure' => false, 'host' => 'localhost', 'url' => 'http://localhost/halaman'])
        // Alamat palsu yang ditaruh pengunjung di depan rantai tidak dipakai.
        ->and(seenThroughProxy(CLOUDFLARE_EDGE, ['X-Forwarded-For' => '192.0.2.66, 203.0.113.9'])['ip'])->toBe('203.0.113.9');

    // Proxy lain bisa ditambahkan sendiri.
    config(['trustedproxy.proxies' => ['198.51.100.0/24']]);
    expect(seenThroughProxy('198.51.100.7', $headers)['ip'])->toBe('203.0.113.9')
        ->and(seenThroughProxy(CLOUDFLARE_EDGE, $headers)['ip'])->toBe(CLOUDFLARE_EDGE);
});

it('tidak memercayai host, port, dan prefix dari proxy', function (): void {
    config(['trustedproxy.proxies' => config('trustedproxy.cloudflare')]);

    expect(seenThroughProxy(CLOUDFLARE_EDGE, [
        'X-Forwarded-For' => '203.0.113.9',
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'hotel-lain.test',
        'X-Forwarded-Port' => '8443',
        'X-Forwarded-Prefix' => '/lain',
    ]))->toBe(['ip' => '203.0.113.9', 'secure' => true, 'host' => 'localhost', 'url' => 'https://localhost/halaman']);
});

it('memberi setiap pengunjung di belakang Cloudflare batas percobaan masuknya sendiri', function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test'], 'trustedproxy.proxies' => config('trustedproxy.cloudflare')]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create();
    Member::factory()->create(['email' => 'tamu@example.test', 'password' => 'rahasia-baru-123']);
    $login = fn (string $visitor, string $password): TestResponse => $this
        ->withServerVariables(['REMOTE_ADDR' => CLOUDFLARE_EDGE, 'HTTP_X_FORWARDED_FOR' => $visitor])
        ->post('http://satu.dominicgroups.test/login', ['email' => 'tamu@example.test', 'password' => $password]);

    foreach (range(1, 5) as $attempt) {
        $login('203.0.113.9', 'salah');
    }

    $login('203.0.113.9', 'rahasia-baru-123')
        ->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 1 menit.']);
    $this->assertGuest('member');

    // Pengunjung lain yang lewat tepi Cloudflare yang sama tidak ikut terkunci.
    $login('203.0.113.77', 'rahasia-baru-123')->assertSessionHasNoErrors();
    $this->assertAuthenticated('member');
});
