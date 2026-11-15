<?php

declare(strict_types=1);

use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
});

it('menampilkan situs grup di host landing', function (): void {
    Hotel::factory()->withDomain('dominic.dominicgroups.test')->create(['name' => 'Dominic Hotel']);

    $this->get('http://dominicgroups.test/')
        ->assertOk()
        ->assertViewIs('landing.home')
        ->assertSee('Dominic Hotel')
        ->assertSee('http://dominic.dominicgroups.test', false);

    expect(app(CurrentHotel::class)->isLanding())->toBeTrue();
});

it('menampilkan hotel yang sesuai dengan host', function (): void {
    Hotel::factory()->withDomain('dominic.dominicgroups.test')->create(['name' => 'Dominic Hotel']);
    Hotel::factory()->withDomain('cor.dominicgroups.test')->create(['name' => 'Cor Hotel']);

    $this->get('http://cor.dominicgroups.test/')
        ->assertOk()
        ->assertViewIs('hotel.home')
        // Judul halaman memakai nama hotel yang sesuai host. Hotel lain hanya muncul di menu pindah hotel.
        ->assertSee('<title>Cor Hotel</title>', false)
        ->assertViewHas('hotel', fn ($hotel): bool => $hotel->name === 'Cor Hotel');

    expect(app(CurrentHotel::class)->require()->name)->toBe('Cor Hotel');
});

it('mengarahkan dua host ke hotel yang sama', function (): void {
    $hotel = Hotel::factory()->withDomain('viena.dominicgroups.test')->create(['name' => 'Viena Hotel']);
    $hotel->domains()->create(['host' => 'fina.dominicgroups.test', 'is_primary' => false]);

    $this->get('http://viena.dominicgroups.test/')->assertOk()->assertSee('Viena Hotel');
    $this->get('http://fina.dominicgroups.test/')->assertOk()->assertSee('Viena Hotel');
});

it('tidak membedakan huruf besar dan kecil pada host', function (): void {
    Hotel::factory()->withDomain('NS.DominicGroups.test')->create(['name' => 'NS Hotel']);

    $this->get('http://ns.dominicgroups.test/')->assertOk()->assertSee('NS Hotel');
});

it('menjawab 404 untuk host yang tidak dikenal', function (): void {
    $this->get('http://lain.dominicgroups.test/')->assertNotFound();
});

it('menjawab 404 untuk hotel yang tidak aktif', function (): void {
    Hotel::factory()->inactive()->withDomain('rosalia.dominicgroups.test')->create();

    $this->get('http://rosalia.dominicgroups.test/')->assertNotFound();
});

it('tidak menampilkan hotel yang tidak aktif di situs grup', function (): void {
    Hotel::factory()->inactive()->withDomain('rosalia.dominicgroups.test')->create(['name' => 'Rosalia Hotel']);

    $this->get('http://dominicgroups.test/')->assertOk()->assertDontSee('Rosalia Hotel');
});
