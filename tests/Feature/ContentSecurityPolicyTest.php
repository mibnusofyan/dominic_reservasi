<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Finder\Finder;

/*
 * Content-Security-Policy (App\Support\ContentSecurityPolicy, middleware SecurityHeaders): hanya di jawaban HTML,
 * dengan nonce gaya baru di setiap request, mengikuti mode di config/site.php, dan tidak dipasang di halaman galat
 * debug atau saat server Vite berjalan di luar produksi. Halaman yang dirender, dan semua view, tidak boleh memuat
 * JavaScript atau gaya inline yang akan ditolak kebijakan ini.
 */

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create();
});

/**
 * Kebijakan yang diharapkan, dengan nonce gaya dari jawaban itu.
 */
function expectedCsp(string $nonce): string
{
    return "default-src 'self'; script-src 'self' https://challenges.cloudflare.com; style-src 'self' 'nonce-{$nonce}'; "
        ."img-src 'self'; font-src 'self'; connect-src 'self'; frame-src https://challenges.cloudflare.com; "
        ."object-src 'none'; base-uri 'self'; frame-ancestors 'self'";
}

/**
 * Memastikan jawaban memuat kebijakan yang diharapkan di header itu, lalu mengembalikan nonce-nya.
 */
function assertCsp(TestResponse $response, string $header = 'Content-Security-Policy'): string
{
    $policy = (string) $response->headers->get($header);

    expect(preg_match("/'nonce-([A-Za-z0-9]{40})'/", $policy, $match))->toBe(1, $header.': '.$policy);
    expect($policy)->toBe(expectedCsp($match[1]));

    return $match[1];
}

/**
 * Memastikan halaman yang dirender tidak memuat kode inline yang akan ditolak: setiap <style> membawa nonce jawaban
 * itu, setiap <script> memuat berkas atau berisi data JSON-LD, dan tidak ada atribut style atau on… di tag mana pun.
 */
function assertNoBlockedInlineCode(TestResponse $response, string $nonce): void
{
    $html = (string) $response->getContent();

    preg_match_all('/<style\b[^>]*>/i', $html, $styles);
    foreach ($styles[0] as $tag) {
        expect($tag)->toBe('<style nonce="'.$nonce.'">');
    }

    preg_match_all('/<script\b[^>]*>/i', $html, $scripts);
    foreach ($scripts[0] as $tag) {
        expect(str_contains($tag, ' src=') || str_contains($tag, 'application/ld+json'))->toBeTrue($tag);
    }

    expect($html)->not->toMatch('/<[^>]+\sstyle\s*=/i')
        ->and($html)->not->toMatch('/<[^>]+\son[a-z]+\s*=/i');
}

it('memasang CSP dengan nonce baru di setiap halaman HTML situs publik, pendaftaran, dan panel admin', function (): void {
    $pages = ['http://dominicgroups.test/', 'http://satu.dominicgroups.test/', 'http://satu.dominicgroups.test/register', 'http://satu.dominicgroups.test/admin/login'];
    $nonces = [];

    foreach ($pages as $url) {
        $response = $this->get($url)->assertOk()->assertHeaderMissing('Content-Security-Policy-Report-Only');
        $nonce = assertCsp($response);
        assertNoBlockedInlineCode($response, $nonce);
        $nonces[] = $nonce;
    }

    expect(array_unique($nonces))->toHaveCount(count($pages));

    // Blok @font-face yang disisipkan Vite (@fonts) di tata letak situs membawa nonce itu.
    $home = $this->get('http://satu.dominicgroups.test/');
    $home->assertSee('<style nonce="'.assertCsp($home).'">', false)->assertSee('@font-face', false);
});

it('memasang CSP di halaman galat dan mode pemeliharaan', function (): void {
    assertCsp($this->get('http://satu.dominicgroups.test/alamat-yang-tidak-ada')->assertNotFound());
    assertCsp($this->get('http://lain.dominicgroups.test/')->assertNotFound());

    // Penanda pemeliharaan disimpan di cache array, bukan di berkas storage/framework/down milik situs lokal.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app()->maintenanceMode()->activate([]);

    assertCsp($this->get('http://satu.dominicgroups.test/')->assertServiceUnavailable());
});

it('tidak memasang CSP di jawaban selain HTML', function (): void {
    Route::get('_uji-pdf', fn () => response('%PDF-1.7', 200, ['Content-Type' => 'application/pdf']));
    Route::get('_uji-json', fn (): array => ['ok' => true]);

    $this->get('http://satu.dominicgroups.test/_uji-pdf')->assertOk()->assertHeaderMissing('Content-Security-Policy');
    $this->get('http://satu.dominicgroups.test/_uji-json')->assertOk()->assertHeaderMissing('Content-Security-Policy');
    $this->get('http://satu.dominicgroups.test/robots.txt')->assertOk()->assertHeaderMissing('Content-Security-Policy');
});

it('mengikuti mode CSP dari pengaturan', function (): void {
    config(['site.csp' => 'report-only']);
    $response = $this->get('http://satu.dominicgroups.test/')->assertHeaderMissing('Content-Security-Policy');
    assertCsp($response, 'Content-Security-Policy-Report-Only');

    config(['site.csp' => 'off']);
    $this->get('http://satu.dominicgroups.test/')
        ->assertHeaderMissing('Content-Security-Policy')
        ->assertHeaderMissing('Content-Security-Policy-Report-Only');

    // Salah ketik tidak mematikan perlindungan.
    config(['site.csp' => 'enforced']);
    assertCsp($this->get('http://satu.dominicgroups.test/'));
});

it('tidak memasang CSP di halaman galat debug, tetapi tetap di halaman galat biasa', function (): void {
    // Galat dicatat palsu supaya tidak ditulis ke log lokal; halamannya tetap dirender penangan galat.
    Exceptions::fake();
    Route::get('_uji-galat', fn () => throw new RuntimeException('galat uji'));
    Route::get('_uji-404', fn () => abort(404));

    config(['app.debug' => true]);
    $this->get('http://satu.dominicgroups.test/_uji-galat')->assertInternalServerError()->assertHeaderMissing('Content-Security-Policy');
    assertCsp($this->get('http://satu.dominicgroups.test/_uji-404')->assertNotFound());

    config(['app.debug' => false]);
    assertCsp($this->get('http://satu.dominicgroups.test/_uji-galat')->assertInternalServerError());
});

it('tidak memasang CSP saat server Vite berjalan, kecuali di produksi', function (): void {
    Route::get('_uji-html', fn (): string => '<p>uji</p>');
    $hot = (string) tempnam(sys_get_temp_dir(), 'vite-hot-');
    file_put_contents($hot, 'http://localhost:5173');
    Vite::useHotFile($hot);

    try {
        $this->get('http://satu.dominicgroups.test/')->assertOk()->assertHeaderMissing('Content-Security-Policy');

        // Berkas hot yang tertinggal di produksi tidak mematikan CSP.
        app()->detectEnvironment(fn (): string => 'production');
        assertCsp($this->get('http://satu.dominicgroups.test/_uji-html')->assertOk());
    } finally {
        unlink($hot);
    }
});

it('mengganti hotel aktif di panel admin tanpa JavaScript inline', function (): void {
    $staff = Staff::factory()->create();
    $staff->hotels()->attach(Hotel::query()->pluck('id'));

    $response = $this->actingAs($staff, 'staff')->get('http://satu.dominicgroups.test/admin')
        ->assertOk()
        ->assertSee('<select id="active-hotel" name="hotel_id" data-submit-on-change', false);

    assertNoBlockedInlineCode($response, assertCsp($response));
});

it('memuat gaya halaman galat dari berkas statis', function (): void {
    $this->get('http://satu.dominicgroups.test/alamat-yang-tidak-ada')
        ->assertNotFound()
        ->assertSee('<link rel="stylesheet" href="/css/errors.css">', false)
        ->assertDontSee('<style', false);

    expect((string) file_get_contents(public_path('css/errors.css')))->toContain('main { max-width: 28rem;');
});

it('tidak memuat JavaScript atau gaya inline di view halaman', function (): void {
    // Templat PDF invoice dirender dompdf, bukan dikirim sebagai halaman HTML, jadi boleh memakai gaya inline.
    $views = Finder::create()->files()->in(resource_path('views'))->name('*.blade.php')->notPath('booking/invoice.blade.php');
    $patterns = [
        'atribut on…' => '/\son[a-z]+\s*=/i',
        'atribut style' => '/\sstyle\s*=/i',
        'elemen <style>' => '/<style\b/i',
        'alamat javascript:' => '/javascript:/i',
        // JSON-LD adalah data, bukan skrip yang dijalankan, jadi tidak terkena CSP.
        '<script> inline' => '/<script\b(?![^>]*\bsrc=)(?![^>]*application\/ld\+json)[^>]*>/i',
    ];
    $found = [];

    foreach ($views as $view) {
        foreach (preg_split('/\R/', $view->getContents()) ?: [] as $number => $line) {
            foreach ($patterns as $label => $pattern) {
                if (preg_match($pattern, $line) === 1) {
                    $found[] = $view->getRelativePathname().':'.($number + 1).' '.$label;
                }
            }
        }
    }

    expect($views->count())->toBeGreaterThan(50)
        ->and($found)->toBe([]);
});
