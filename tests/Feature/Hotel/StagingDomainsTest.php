<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelDomain;

/*
 * hotels:staging-domains, dijalankan di staging setelah legacy:import. Domain produksi hasil impor dipasangkan dengan host
 * di bawah induk staging, dan pasangannya menjadi domain utama, supaya tautan antarhotel tidak mengarah ke situs produksi.
 */

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.satriatech.com', 'www.dominicgroups.satriatech.com']]);
});

/**
 * Dua hotel seperti hasil impor: domain produksi pertama menjadi domain utama, dan Viena punya domain kedua.
 *
 * @return array{Hotel, Hotel}
 */
function importedHotels(): array
{
    $dominic = Hotel::factory()->withDomain('dominic.dominicgroups.com')->create(['name' => 'Dominic Hotel']);
    $viena = Hotel::factory()->withDomain('viena.dominicgroups.com')->create(['name' => 'Viena Hotel']);
    $viena->domains()->create(['host' => 'fina.dominicgroups.com', 'is_primary' => false]);

    return [$dominic, $viena];
}

/**
 * Domain hotel dalam urutan id, beserta tanda domain utamanya.
 *
 * @return array<string, bool>
 */
function hostsOf(Hotel $hotel): array
{
    return $hotel->domains()->orderBy('id')->pluck('is_primary', 'host')->map(fn (mixed $primary): bool => (bool) $primary)->all();
}

function stagingDomains(array $options = []): array
{
    return ['parent' => 'dominicgroups.satriatech.com', ...$options];
}

it('memasangkan domain produksi dengan host staging dan menjadikan pasangan domain utamanya domain utama', function (): void {
    [$dominic, $viena] = importedHotels();

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsTable(['ID', 'Hotel', 'Host staging', 'Utama'], [
            [(string) $dominic->id, 'Dominic Hotel', 'dominic.dominicgroups.satriatech.com', 'ya'],
            [(string) $viena->id, 'Viena Hotel', 'viena.dominicgroups.satriatech.com', 'ya'],
            [(string) $viena->id, 'Viena Hotel', 'fina.dominicgroups.satriatech.com', ''],
        ])
        // Tabel hanya memuat host staging, untuk dicocokkan dengan Sub Domain di CyberPanel.
        ->doesntExpectOutputToContain('dominic.dominicgroups.com')
        ->expectsOutputToContain('Host staging dibuat: 3. Domain utama diganti: 2 hotel.')
        ->expectsOutputToContain('Host baru juga perlu record DNS dan Sub Domain di CyberPanel (bukan Domain Alias), dengan sertifikat HTTPS sendiri')
        ->assertSuccessful();

    expect(hostsOf($dominic))->toBe([
        'dominic.dominicgroups.com' => false,
        'dominic.dominicgroups.satriatech.com' => true,
    ])->and(hostsOf($viena))->toBe([
        'viena.dominicgroups.com' => false,
        'fina.dominicgroups.com' => false,
        'viena.dominicgroups.satriatech.com' => true,
        'fina.dominicgroups.satriatech.com' => false,
    ]);

    // Tautan situs grup kini menuju host staging, bukan situs produksi.
    $this->get('http://dominicgroups.satriatech.com/')
        ->assertOk()
        ->assertSee('http://dominic.dominicgroups.satriatech.com', false)
        ->assertDontSee('dominic.dominicgroups.com', false);
});

it('aman dijalankan berulang', function (): void {
    [$dominic, $viena] = importedHotels();
    $this->artisan('hotels:staging-domains', stagingDomains())->assertSuccessful();
    $after = [hostsOf($dominic), hostsOf($viena)];

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsOutputToContain('Tidak ada yang berubah: setiap hotel sudah memakai host staging sebagai domain utama.')
        ->doesntExpectOutputToContain('Host staging dibuat')
        ->doesntExpectOutputToContain('Host baru juga perlu')
        ->assertSuccessful();

    expect([hostsOf($dominic), hostsOf($viena)])->toBe($after);
});

it('mempertahankan domain utama staging yang dipilih staf', function (): void {
    [, $viena] = importedHotels();
    $this->artisan('hotels:staging-domains', stagingDomains())->assertSuccessful();
    $viena->domains()->update(['is_primary' => false]);
    $viena->domains()->where('host', 'fina.dominicgroups.satriatech.com')->update(['is_primary' => true]);

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsOutputToContain('Tidak ada yang berubah')
        ->assertSuccessful();

    expect(array_keys(array_filter(hostsOf($viena))))->toBe(['fina.dominicgroups.satriatech.com']);
});

it('membuat ulang host staging yang terhapus sebagai domain kedua, tanpa mengganti domain utama', function (): void {
    [, $viena] = importedHotels();
    $this->artisan('hotels:staging-domains', stagingDomains())->assertSuccessful();
    $viena->domains()->where('host', 'fina.dominicgroups.satriatech.com')->delete();

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsOutputToContain('Host staging dibuat: 1. Domain utama diganti: 0 hotel.')
        ->assertSuccessful();

    expect(hostsOf($viena))->toBe([
        'viena.dominicgroups.com' => false,
        'fina.dominicgroups.com' => false,
        'viena.dominicgroups.satriatech.com' => true,
        'fina.dominicgroups.satriatech.com' => false,
    ]);
});

it('setelah impor ulang, domain utama kembali mengikuti domain utama produksi', function (): void {
    [, $viena] = importedHotels();
    $this->artisan('hotels:staging-domains', stagingDomains())->assertSuccessful();

    // Staf memilih fina di panel staging, lalu impor ulang menjadikan domain produksi viena domain utama lagi.
    $viena->domains()->update(['is_primary' => false]);
    $viena->domains()->whereIn('host', ['fina.dominicgroups.satriatech.com', 'viena.dominicgroups.com'])->update(['is_primary' => true]);

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsOutputToContain('Host staging dibuat: 0. Domain utama diganti: 1 hotel.')
        ->doesntExpectOutputToContain('Host baru juga perlu')
        ->assertSuccessful();

    expect(hostsOf($viena))->toBe([
        'viena.dominicgroups.com' => false,
        'fina.dominicgroups.com' => false,
        'viena.dominicgroups.satriatech.com' => true,
        'fina.dominicgroups.satriatech.com' => false,
    ]);
});

it('tanpa domain utama produksi maupun staging, memakai pasangan domain produksi pertama', function (): void {
    // Seperti database lokal setelah HotelSeeder: domain .localhost yang menjadi domain utama.
    $viena = Hotel::factory()->withDomain('viena.localhost')->create();
    $viena->domains()->createMany([
        ['host' => 'viena.dominicgroups.com', 'is_primary' => false],
        ['host' => 'fina.dominicgroups.com', 'is_primary' => false],
    ]);

    $this->artisan('hotels:staging-domains', stagingDomains())->assertSuccessful();

    expect(hostsOf($viena))->toBe([
        'viena.localhost' => false,
        'viena.dominicgroups.com' => false,
        'fina.dominicgroups.com' => false,
        'viena.dominicgroups.satriatech.com' => true,
        'fina.dominicgroups.satriatech.com' => false,
    ]);
});

it('hanya memasangkan host satu tingkat di bawah induk produksi', function (): void {
    $hotel = Hotel::factory()->withDomain('cor.dominicgroups.com')->create();
    $hotel->domains()->createMany([
        ['host' => 'www.cor.dominicgroups.com', 'is_primary' => false],
        ['host' => 'cordominicgroups.com', 'is_primary' => false],
    ]);

    $this->artisan('hotels:staging-domains', stagingDomains())->assertSuccessful();

    expect(hostsOf($hotel))->toBe([
        'cor.dominicgroups.com' => false,
        'www.cor.dominicgroups.com' => false,
        'cordominicgroups.com' => false,
        'cor.dominicgroups.satriatech.com' => true,
    ]);
});

it('memakai induk produksi lain lewat --from, juga bila induk staging berada di bawahnya', function (): void {
    $hotel = Hotel::factory()->withDomain('cor.hotelgrup.co.id')->create();
    $arguments = ['parent' => 'staging.hotelgrup.co.id', '--from' => 'hotelgrup.co.id'];

    $this->artisan('hotels:staging-domains', $arguments)->assertSuccessful();
    $this->artisan('hotels:staging-domains', $arguments)->expectsOutputToContain('Tidak ada yang berubah')->assertSuccessful();

    expect(hostsOf($hotel))->toBe([
        'cor.hotelgrup.co.id' => false,
        'cor.staging.hotelgrup.co.id' => true,
    ]);
});

it('menerima induk dengan huruf besar dan spasi di tepi', function (): void {
    $hotel = Hotel::factory()->withDomain('cor.dominicgroups.com')->create();

    $this->artisan('hotels:staging-domains', ['parent' => ' Dominicgroups.Satriatech.COM ', '--from' => ' DominicGroups.com '])
        ->assertSuccessful();

    expect(hostsOf($hotel))->toBe([
        'cor.dominicgroups.com' => false,
        'cor.dominicgroups.satriatech.com' => true,
    ]);
});

it('memproses hotel nonaktif dan melewati hotel tanpa domain produksi', function (): void {
    $inactive = Hotel::factory()->inactive()->withDomain('ns.dominicgroups.com')->create(['name' => 'NS Hotel']);
    $custom = Hotel::factory()->withDomain('hotelku.test')->create(['name' => 'Hotelku']);

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsOutputToContain("Dilewati: hotel {$custom->id} (Hotelku) tidak punya domain di bawah dominicgroups.com.")
        ->assertSuccessful();

    expect(hostsOf($inactive))->toBe([
        'ns.dominicgroups.com' => false,
        'ns.dominicgroups.satriatech.com' => true,
    ])->and(hostsOf($custom))->toBe(['hotelku.test' => true]);
});

it('gagal bila tidak ada domain hotel di bawah induk produksi', function (): void {
    $hotel = Hotel::factory()->withDomain('dominic.dominicgroups.com')->create();

    $this->artisan('hotels:staging-domains', stagingDomains(['--from' => 'dominicgroups.co.id']))
        ->expectsOutputToContain('Tidak ada domain hotel di bawah dominicgroups.co.id. Jalankan legacy:import dulu, atau periksa --from.')
        ->assertFailed();

    expect(hostsOf($hotel))->toBe(['dominic.dominicgroups.com' => true]);
});

it('menolak induk yang tidak sah, tanpa mengubah apa pun', function (array $arguments, string $message): void {
    [$dominic, $viena] = importedHotels();
    $before = [hostsOf($dominic), hostsOf($viena)];

    $this->artisan('hotels:staging-domains', $arguments)->expectsOutputToContain($message)->assertFailed();

    expect([hostsOf($dominic), hostsOf($viena)])->toBe($before);
})->with([
    'dengan skema' => [['parent' => 'https://dominicgroups.satriatech.com'], 'Tulis induk host tanpa skema'],
    'dengan garis miring' => [['parent' => 'dominicgroups.satriatech.com/'], 'Tulis induk host tanpa skema'],
    'satu label' => [['parent' => 'localhost'], 'Tulis induk host tanpa skema'],
    'induk produksi tidak sah' => [['parent' => 'dominicgroups.satriatech.com', '--from' => 'dominicgroups'], 'Tulis induk host tanpa skema'],
    'sama dengan induk produksi' => [['parent' => 'dominicgroups.com'], 'Induk staging harus berbeda dari induk domain produksi.'],
]);

it('membatalkan semuanya bila host staging sudah milik hotel lain', function (): void {
    [$dominic, $viena] = importedHotels();
    $other = Hotel::factory()->withDomain('fina.dominicgroups.satriatech.com')->create();
    $before = [hostsOf($dominic), hostsOf($viena), hostsOf($other)];

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsOutputToContain("fina.dominicgroups.satriatech.com sudah terdaftar untuk hotel {$other->id}.")
        ->expectsOutputToContain('Tidak ada yang diubah.')
        ->assertFailed();

    expect([hostsOf($dominic), hostsOf($viena), hostsOf($other)])->toBe($before);
});

it('menolak host staging yang dipakai situs grup', function (): void {
    $hotel = Hotel::factory()->withDomain('www.dominicgroups.com')->create();

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsOutputToContain('www.dominicgroups.satriatech.com dipakai situs grup (LANDING_HOSTS).')
        ->expectsOutputToContain('Tidak ada yang diubah.')
        ->assertFailed();

    expect(hostsOf($hotel))->toBe(['www.dominicgroups.com' => true]);
});

it('ditolak di produksi', function (): void {
    [$dominic] = importedHotels();
    $this->app['env'] = 'production';

    $this->artisan('hotels:staging-domains', stagingDomains())
        ->expectsOutputToContain('Perintah ini hanya untuk staging.')
        ->assertFailed();

    expect(hostsOf($dominic))->toBe(['dominic.dominicgroups.com' => true])
        ->and(HotelDomain::query()->where('host', 'like', '%.satriatech.com')->exists())->toBeFalse();
});
