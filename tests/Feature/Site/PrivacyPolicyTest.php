<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Support\MarkdownPage;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
});

it('tampil di situs grup dan di situs hotel, dengan daftar isi', function (): void {
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create();

    foreach (['http://dominicgroups.test/privacy-policy', 'http://satu.dominicgroups.test/privacy-policy'] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee('<h1 class="section-title mt-2">Kebijakan Privasi</h1>', false)
            ->assertSee('href="#1-siapa-kami"', false)
            ->assertSee('<h2 id="1-siapa-kami">1. Siapa kami</h2>', false)
            ->assertSee('Undang-Undang Nomor 27 Tahun 2022');
    }
});

it('tidak menampilkan catatan pengembang di dalam berkas teks', function (): void {
    $this->get('http://dominicgroups.test/privacy-policy')
        ->assertOk()
        ->assertDontSee('TEKS SEMENTARA')
        ->assertDontSee('<!--', false);
});

it('menampilkan versi bahasa Inggris setelah bahasa diganti', function (): void {
    $this->get('http://dominicgroups.test/lang/en');

    $this->get('http://dominicgroups.test/privacy-policy')
        ->assertOk()
        ->assertSee('Privacy Policy')
        ->assertSee('<h2 id="1-who-we-are">1. Who we are</h2>', false)
        ->assertDontSee('Siapa kami');
});

it('menampilkan kontak setiap hotel yang aktif', function (): void {
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'name' => 'Hotel Satu', 'email' => 'satu@example.test', 'phone' => '(0281) 123456',
    ]);
    Hotel::factory()->inactive()->create(['name' => 'Hotel Tutup', 'email' => 'tutup@example.test']);

    $this->get('http://dominicgroups.test/privacy-policy')
        ->assertOk()
        ->assertSee('Hotel Satu')
        ->assertSee('mailto:satu@example.test', false)
        ->assertSee('tel:+62281123456', false)
        ->assertDontSee('Hotel Tutup');
});

it('menautkan kebijakan privasi dari kaki setiap halaman', function (): void {
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create();

    $this->get('http://dominicgroups.test/')->assertSee('href="http://dominicgroups.test/privacy-policy"', false);
    $this->get('http://satu.dominicgroups.test/')->assertSee('href="http://satu.dominicgroups.test/privacy-policy"', false);
});

it('membuang HTML mentah dan tautan berbahaya dari Markdown, dan memberi id unik pada judul', function (): void {
    $page = MarkdownPage::render(implode("\n\n", [
        '<!-- catatan -->',
        '<script>alert(1)</script>',
        '## Data & cookie',
        '[klik](javascript:alert(1)) dan [aman](https://example.test)',
        '## Data & cookie',
    ]));

    expect($page['html'])->not->toContain('<script>')
        ->not->toContain('catatan')
        ->not->toContain('javascript:')
        ->toContain('<a href="https://example.test">aman</a>')
        ->toContain('<h2 id="data-cookie">Data &amp; cookie</h2>')
        ->toContain('<h2 id="data-cookie-2">Data &amp; cookie</h2>')
        ->and($page['toc'])->toBe([
            ['id' => 'data-cookie', 'title' => 'Data & cookie'],
            ['id' => 'data-cookie-2', 'title' => 'Data & cookie'],
        ]);
});

it('punya teks untuk setiap bahasa situs, dengan judul bagian yang sama jumlahnya', function (): void {
    $sections = [];

    foreach (array_keys((array) config('site.locales')) as $locale) {
        $path = resource_path("content/privacy-policy/{$locale}.md");
        expect(is_file($path))->toBeTrue("Teks kebijakan privasi untuk bahasa {$locale} tidak ada.");
        $sections[$locale] = count(MarkdownPage::render((string) file_get_contents($path))['toc']);
    }

    expect(array_unique($sections))->toHaveCount(1);
});
