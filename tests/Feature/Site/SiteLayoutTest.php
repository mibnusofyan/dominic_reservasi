<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
});

it('memakai bahasa Indonesia sebagai bawaan dan berganti ke Inggris lewat pemilih bahasa', function (): void {
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create();

    $this->get('http://dominicgroups.test/')->assertOk()->assertSee('Hotel kami')->assertSee('lang="id"', false);

    $this->from('http://dominicgroups.test/')
        ->get('http://dominicgroups.test/lang/en')
        ->assertRedirect('http://dominicgroups.test/');

    $this->get('http://dominicgroups.test/')->assertOk()->assertSee('Our hotels')->assertSee('lang="en"', false);
});

it('menolak kode bahasa yang tidak didukung', function (): void {
    $this->get('http://dominicgroups.test/lang/zh')->assertNotFound();
});

it('tidak mengikuti halaman asal dari situs lain saat berganti bahasa', function (): void {
    $this->from('https://situs-lain.example/jebakan')
        ->get('http://dominicgroups.test/lang/en')
        ->assertRedirect('http://dominicgroups.test');
});

it('menampilkan hotel lain di menu dan kontak hotel di kaki halaman', function (): void {
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'name' => 'Hotel Satu',
        'phone' => '(0281) 123456',
        'mobile_phone' => '0812-3456-7890',
        'staff_whatsapp_number' => '0899 1111 2222',
        'email' => 'satu@example.test',
        'social_links' => ['instagram' => ['url' => 'https://instagram.example/satu', 'label' => '@satu']],
    ]);
    Hotel::factory()->withDomain('dua.dominicgroups.test')->create(['name' => 'Hotel Dua']);
    Hotel::factory()->inactive()->withDomain('tutup.dominicgroups.test')->create(['name' => 'Hotel Tutup']);

    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSee('href="http://dua.dominicgroups.test"', false)
        ->assertSee('Hotel Dua')
        ->assertDontSee('Hotel Tutup')
        ->assertSee('href="tel:+62281123456"', false)
        ->assertSee('href="tel:+6281234567890"', false)
        ->assertSee('mailto:satu@example.test', false)
        // wa.me hanya menerima nomor internasional; nomor WhatsApp petugas tidak pernah tampil.
        ->assertSee('href="https://wa.me/6281234567890"', false)
        ->assertDontSee('6289911112222')->assertDontSee('0899 1111 2222')
        ->assertSee('https://instagram.example/satu', false);
});

it('menulis nomor telepon kantor dan ponsel yang sama satu kali saja', function (): void {
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'phone' => '0858 5877 8888',
        'mobile_phone' => '0858 5877 8888',
    ]);

    expect(substr_count((string) $this->get('http://satu.dominicgroups.test/')->getContent(), 'href="tel:+6285858778888"'))->toBe(1);
});

it('memilih terjemahan menurut bahasa, lalu jatuh ke bahasa yang tersedia', function (): void {
    $hotel = Hotel::factory()->create();
    $content = HotelContent::query()->create([
        'hotel_id' => $hotel->id,
        'overview_title' => ['id' => 'Selamat datang', 'en' => 'Welcome'],
        'overview_description' => ['en' => 'About us'],
    ]);

    expect($content->translated('overview_title'))->toBe('Selamat datang')
        // Terjemahan Indonesia tidak ada: yang tersedia dipakai.
        ->and($content->translated('overview_description'))->toBe('About us')
        ->and($content->translated('section_titles'))->toBeNull();

    app()->setLocale('en');

    expect($content->translated('overview_title'))->toBe('Welcome');
});
