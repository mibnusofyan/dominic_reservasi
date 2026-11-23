<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelDomain;
use App\Domain\Hotel\HotelHistory;
use App\Domain\Staff\Staff;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost', 'dominicgroups.test']]);
    $this->admin = Staff::factory()->superAdmin()->create();
    $this->hotel = Hotel::factory()->inactive()->create(['code' => 'BARU', 'name' => 'Hotel Baru']);
    $this->back = route('admin.hotels.edit', ['hotel' => $this->hotel->id]).'#domain';
});

/**
 * Daftar perubahan di jejak hotel, terlama lebih dulu.
 *
 * @return list<mixed>
 */
function hotelDomainChanges(Hotel $hotel): array
{
    return array_values(Activity::query()->inLog(HotelHistory::LOG)->forSubject($hotel)->orderBy('id')->get()
        ->map(fn (Activity $entry): mixed => $entry->getProperty('changes'))->all());
}

it('menambahkan domain, dan domain pertama menjadi domain utama', function (): void {
    $url = '/admin/hotels/'.$this->hotel->id.'/domains';

    // Alamat yang ditempel dari browser diterima.
    $this->actingAs($this->admin, 'staff')->post($url, ['host' => ' HTTPS://Baru.DominicGroups.Test/ '])
        ->assertRedirect($this->back)
        ->assertSessionHas('status', 'Domain baru.dominicgroups.test ditambahkan.');
    $this->actingAs($this->admin, 'staff')->post($url, ['host' => 'www.baru.dominicgroups.test'])->assertSessionHasNoErrors();
    expect($this->hotel->domains()->orderBy('id')->get()->map(fn (HotelDomain $domain): array => [$domain->host, $domain->is_primary])->all())
        ->toBe([['baru.dominicgroups.test', true], ['www.baru.dominicgroups.test', false]]);

    // Domain baru yang dijadikan domain utama menggantikan domain utama yang lama.
    $this->actingAs($this->admin, 'staff')->post($url, ['host' => 'baru2.dominicgroups.test', 'primary' => '1'])->assertSessionHasNoErrors();
    expect($this->hotel->domains()->where('is_primary', true)->pluck('host')->all())->toBe(['baru2.dominicgroups.test'])
        ->and(hotelDomainChanges($this->hotel))->toBe([
            ['Domain ditambahkan: baru.dominicgroups.test (utama)'],
            ['Domain ditambahkan: www.baru.dominicgroups.test'],
            ['Domain ditambahkan: baru2.dominicgroups.test (utama)'],
        ]);

    // Setelah diaktifkan, situsnya terbuka lewat domain utama, dan domain kedua di bawah induk yang sama dialihkan ke sana.
    $this->hotel->update(['is_active' => true]);
    $this->get('http://baru2.dominicgroups.test/')->assertOk()->assertSee('Hotel Baru');
    $this->get('http://baru.dominicgroups.test/')->assertRedirect('http://baru2.dominicgroups.test/');
});

it('menolak domain yang tidak sah', function (): void {
    Hotel::factory()->withDomain('lain.dominicgroups.test')->create();
    $url = '/admin/hotels/'.$this->hotel->id.'/domains';
    $format = 'Tulis nama domainnya saja, misalnya dominic.dominicgroups.com, tanpa garis miring dan port.';

    foreach ([
        ['', 'Domain wajib diisi.'],
        ['localhost', $format],
        ['baru.dominicgroups.test/kamar', $format],
        ['baru.dominicgroups.test:8000', $format],
        ['baru_hotel.dominicgroups.test', $format],
        ['-baru.dominicgroups.test', $format],
        ['baru.dominicgroups.123', $format],
        ['dominicgroups.test', 'Domain ini dipakai situs grup dan panel admin.'],
        ['LAIN.dominicgroups.test', 'Domain ini sudah terdaftar.'],
        [str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.test', 'Domain paling banyak 191 karakter.'],
    ] as [$host, $message]) {
        $this->actingAs($this->admin, 'staff')->post($url, ['host' => $host])->assertSessionHasErrorsIn('domain', ['host' => $message]);
    }

    expect($this->hotel->domains()->count())->toBe(0)
        ->and(hotelDomainChanges($this->hotel))->toBe([]);
});

it('mengganti domain utama', function (): void {
    $first = $this->hotel->domains()->create(['host' => 'baru.dominicgroups.test', 'is_primary' => true]);
    $second = $this->hotel->domains()->create(['host' => 'www.baru.dominicgroups.test', 'is_primary' => false]);
    $url = '/admin/hotels/'.$this->hotel->id.'/domains/'.$second->id.'/primary';

    $this->actingAs($this->admin, 'staff')->get('/admin/hotels/'.$this->hotel->id.'/edit')
        ->assertSeeInOrder(['baru.dominicgroups.test', 'Utama', 'www.baru.dominicgroups.test', 'Jadikan utama']);

    $this->actingAs($this->admin, 'staff')->put($url)
        ->assertRedirect($this->back)
        ->assertSessionHas('status', 'Domain www.baru.dominicgroups.test kini menjadi domain utama.');
    expect($first->fresh()?->is_primary)->toBeFalse()
        ->and($second->fresh()?->is_primary)->toBeTrue()
        ->and($this->hotel->fresh()?->url())->toMatch('~^http://www\.baru\.dominicgroups\.test(:\d+)?$~');

    $this->actingAs($this->admin, 'staff')->put($url)
        ->assertSessionHas('status', 'Domain www.baru.dominicgroups.test sudah menjadi domain utama.');
    expect(hotelDomainChanges($this->hotel))->toBe([['Domain utama: www.baru.dominicgroups.test']]);

    // Domain utama tampil paling atas.
    $this->actingAs($this->admin, 'staff')->get('/admin/hotels/'.$this->hotel->id.'/edit')
        ->assertSeeInOrder(['id="domain-'.$second->id.'"', 'Utama', 'id="domain-'.$first->id.'"', 'Jadikan utama'], false);
});

it('menghapus domain tanpa meninggalkan hotel aktif tanpa domain utama', function (): void {
    $this->hotel->update(['is_active' => true]);
    $primary = $this->hotel->domains()->create(['host' => 'baru.dominicgroups.test', 'is_primary' => true]);
    $other = $this->hotel->domains()->create(['host' => 'www.baru.dominicgroups.test', 'is_primary' => false]);
    // Alamat lengkap: permintaan beralamat relatif memakai host permintaan sebelumnya, di sini situs hotel.
    $url = fn (HotelDomain $domain): string => rtrim((string) config('app.url'), '/').'/admin/hotels/'.$this->hotel->id.'/domains/'.$domain->id;
    $this->get('http://www.baru.dominicgroups.test/')->assertOk();

    $this->actingAs($this->admin, 'staff')->delete($url($primary))
        ->assertRedirect($this->back)
        ->assertSessionHas('error', 'Jadikan domain lain domain utama dulu, baru hapus domain ini.');
    $this->actingAs($this->admin, 'staff')->delete($url($other))
        ->assertRedirect($this->back)
        ->assertSessionHas('status', 'Domain www.baru.dominicgroups.test dihapus.');
    $this->get('http://www.baru.dominicgroups.test/')->assertNotFound();

    $this->actingAs($this->admin, 'staff')->delete($url($primary))
        ->assertSessionHas('error', 'Hotel aktif harus punya domain. Tambahkan domain lain dulu, atau nonaktifkan hotelnya.');
    expect($this->hotel->domains()->pluck('host')->all())->toBe(['baru.dominicgroups.test']);

    // Domain terakhir hotel nonaktif boleh dihapus.
    $this->hotel->update(['is_active' => false]);
    $this->actingAs($this->admin, 'staff')->delete($url($primary))->assertSessionHas('status', 'Domain baru.dominicgroups.test dihapus.');
    expect($this->hotel->domains()->count())->toBe(0)
        ->and(hotelDomainChanges($this->hotel))->toBe([['Domain dihapus: www.baru.dominicgroups.test'], ['Domain dihapus: baru.dominicgroups.test']]);
});

it('menjawab 404 untuk domain milik hotel lain', function (): void {
    $foreign = Hotel::factory()->withDomain('lain.dominicgroups.test')->create()->domains()->sole();
    $this->hotel->domains()->create(['host' => 'baru.dominicgroups.test', 'is_primary' => true]);
    $base = '/admin/hotels/'.$this->hotel->id.'/domains/'.$foreign->id;

    $this->actingAs($this->admin, 'staff')->put($base.'/primary')->assertNotFound();
    $this->actingAs($this->admin, 'staff')->delete($base)->assertNotFound();
    $this->actingAs($this->admin, 'staff')->delete('/admin/hotels/'.$this->hotel->id.'/domains/99999')->assertNotFound();

    expect($foreign->fresh()?->is_primary)->toBeTrue()
        ->and(hotelDomainChanges($this->hotel))->toBe([]);
});
