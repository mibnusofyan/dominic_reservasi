<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelEvent;
use App\Domain\Hotel\HotelHistory;
use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost', 'dominicgroups.test']]);
    Storage::fake('public');
    $this->admin = Staff::factory()->superAdmin()->create(['first_name' => 'Admin', 'last_name' => 'Utama']);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'code' => 'SATU', 'name' => 'Hotel Satu', 'address' => "Jl. Contoh 1\nPurwokerto", 'email' => 'info@satu.test',
        'phone' => '(0281) 123456', 'mobile_phone' => '0812-3456-7890', 'offers_pickup' => true,
        'social_links' => [
            'twitter' => ['url' => 'https://twitter.com/hotelsatu', 'label' => 'hotelsatu'],
            'facebook' => ['url' => 'https://facebook.com/hotelsatu', 'label' => null],
        ],
    ]);
});

/**
 * Isian formulir hotel dari data hotel sekarang, dengan perubahan tertentu.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function hotelForm(Hotel $hotel, array $overrides = []): array
{
    $social = [];
    foreach (array_keys(Hotel::SOCIAL_NETWORKS) as $network) {
        $social[$network] = ['url' => $hotel->social_links[$network]['url'] ?? '', 'label' => $hotel->social_links[$network]['label'] ?? ''];
    }

    return array_replace([
        'form' => 'hotel', 'name' => $hotel->name, 'description' => $hotel->description ?? '', 'address' => $hotel->address ?? '',
        'email' => $hotel->email ?? '', 'phone' => $hotel->phone ?? '', 'mobile_phone' => $hotel->mobile_phone ?? '',
        'maps_url' => $hotel->maps_url ?? '', 'reservation_email' => $hotel->reservation_email ?? '',
        'staff_whatsapp_number' => $hotel->staff_whatsapp_number ?? '', 'social' => $social,
        'offers_pickup' => $hotel->offers_pickup ? '1' : null, 'is_active' => $hotel->is_active ? '1' : null,
    ], $overrides);
}

it('menampilkan semua hotel beserta domain utama, jumlah kamar, dan statusnya', function (): void {
    $this->hotel->domains()->create(['host' => 'www.satu.dominicgroups.test', 'is_primary' => false]);
    roomFor($this->hotel);
    roomFor($this->hotel);
    $new = Hotel::factory()->inactive()->create(['code' => 'BARU', 'name' => 'Hotel Baru']);
    Hotel::factory()->create(['code' => 'LAMA', 'name' => 'Hotel Terhapus'])->delete();

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/hotels')
        ->assertOk()
        ->assertSee('<title>Hotel — Panel Admin</title>', false)
        ->assertSeeInOrder(['Hotel Satu</a>', 'Hotel Baru</a>'], false)
        ->assertDontSee('Hotel Terhapus')
        ->getContent();

    $row = fn (Hotel $hotel): string => Str::before(Str::after($html, 'id="hotel-'.$hotel->id.'"'), '</tr>');
    expect($row($this->hotel))->toContain('SATU')->toContain('satu.dominicgroups.test')->toContain('dan 1 domain lain')
        ->toContain('>2</td>')->toContain('Aktif')->not->toContain('Nonaktif')
        ->and($row($new))->toContain('BARU')->toContain('Belum ada domain')->toContain('>0</td>')->toContain('Nonaktif');
});

it('membuka halaman hotel hanya untuk super admin', function (): void {
    $domain = $this->hotel->domains()->sole();
    $base = '/admin/hotels/'.$this->hotel->id;
    $requests = [
        ['get', '/admin/hotels'], ['get', '/admin/hotels/create'], ['post', '/admin/hotels'], ['get', $base.'/edit'], ['put', $base],
        ['post', $base.'/domains'], ['put', $base.'/domains/'.$domain->id.'/primary'], ['delete', $base.'/domains/'.$domain->id],
    ];

    foreach ($requests as [$method, $uri]) {
        $this->{$method}($uri)->assertRedirect(route('admin.login'));
    }

    // Semua hak modul, termasuk hotels.manage untuk konten beranda, tetap tidak cukup untuk data hotel.
    Permissions::ensure(array_keys(Permissions::MODULES));
    $manager = Role::findOrCreate('Manajer', 'staff');
    $manager->syncPermissions(array_keys(Permissions::MODULES));
    $staff = Staff::factory()->create();
    $staff->assignRole($manager);
    $staff->hotels()->attach($this->hotel);

    foreach ($requests as [$method, $uri]) {
        $this->actingAs($staff, 'staff')->{$method}($uri)->assertForbidden();
    }

    $menu = 'href="'.route('admin.hotels.index').'"';
    $this->actingAs($staff, 'staff')->get('/admin')->assertOk()->assertDontSee($menu, false);
    $this->actingAs($this->admin, 'staff')->get('/admin')->assertOk()->assertSee($menu, false);
    expect(Hotel::query()->count())->toBe(1)
        ->and($this->hotel->domains()->count())->toBe(1);
});

it('menambahkan hotel baru dalam keadaan nonaktif', function (): void {
    $response = $this->actingAs($this->admin, 'staff')->post('/admin/hotels', ['code' => 'baru2', 'name' => 'Hotel Baru']);

    $new = Hotel::query()->where('code', 'BARU2')->sole();
    $response->assertRedirect(route('admin.hotels.edit', ['hotel' => $new->id]))
        ->assertSessionHas('status', 'Hotel Baru ditambahkan dalam keadaan nonaktif. Lengkapi datanya dan tambahkan domainnya, lalu aktifkan setelah kamar dan harganya siap.');
    expect($new->only(['name', 'offers_pickup', 'is_active']))->toBe(['name' => 'Hotel Baru', 'offers_pickup' => false, 'is_active' => false])
        ->and($new->domains)->toBeEmpty()
        ->and(Activity::query()->inLog(HotelHistory::LOG)->forSubject($new)->sole()->only(['description', 'causer_id']))
        ->toBe(['description' => 'Hotel ditambahkan', 'causer_id' => $this->admin->id]);

    // Super admin bisa memilih hotel nonaktif itu di panel untuk menyiapkannya.
    $this->actingAs($this->admin, 'staff')->get('/admin/hotels/'.$new->id.'/edit')
        ->assertOk()
        ->assertSee('>Hotel Baru (nonaktif)</option>', false)
        ->assertSee('Hotel ini belum punya domain, jadi belum bisa diaktifkan.')
        ->assertDontSee('name="primary"', false)
        ->assertDontSee('>Buka situs</a>', false);
});

it('menolak kode dan nama hotel baru yang tidak sah', function (): void {
    Hotel::factory()->create(['code' => 'LAMA'])->delete();
    $codeRule = 'Kode terdiri dari 2 sampai 10 huruf atau angka, diawali huruf.';

    foreach ([
        [['code' => ''], 'code', 'Kode wajib diisi.'],
        [['code' => 'D'], 'code', $codeRule],
        [['code' => '1AB'], 'code', $codeRule],
        [['code' => 'AB-C'], 'code', $codeRule],
        [['code' => 'ABCDEFGHIJK'], 'code', $codeRule],
        [['code' => 'satu'], 'code', 'Kode ini sudah dipakai hotel lain.'],
        [['code' => 'lama'], 'code', 'Kode ini sudah dipakai hotel lain.'],
        [['name' => ''], 'name', 'Nama hotel wajib diisi.'],
        [['name' => str_repeat('a', 151)], 'name', 'Nama hotel paling banyak 150 karakter.'],
    ] as [$overrides, $field, $message]) {
        $this->actingAs($this->admin, 'staff')->post('/admin/hotels', $overrides + ['code' => 'BARU', 'name' => 'Hotel Baru'])
            ->assertSessionHasErrors([$field => $message]);
    }

    expect(Hotel::query()->count())->toBe(1);
});

it('mengubah data hotel, mencatat perubahannya, dan menampilkannya di situs', function (): void {
    $form = hotelForm($this->hotel, [
        'name' => 'Hotel Satu Baru',
        'description' => "Baris satu.\r\nBaris dua.",
        'address' => "Jl. Contoh 2\r\nPurwokerto",
        'email' => 'halo@satu.test',
        'reservation_email' => 'resv@satu.test, manajer@satu.test',
        'phone' => '+62 281 123456',
        'staff_whatsapp_number' => '0813 1111 2222',
        'maps_url' => 'https://maps.google.com/?q=satu',
        'social' => [
            'facebook' => ['url' => 'https://facebook.com/hotelsatu', 'label' => ''],
            'instagram' => ['url' => 'https://instagram.com/hotelsatu', 'label' => '@hotelsatu'],
            'twitter' => ['url' => '', 'label' => ''],
            'youtube' => ['url' => '', 'label' => ''],
        ],
        'offers_pickup' => null,
    ]);

    $this->actingAs($this->admin, 'staff')->put('/admin/hotels/'.$this->hotel->id, $form)
        ->assertRedirect(route('admin.hotels.edit', ['hotel' => $this->hotel->id]))
        ->assertSessionHas('status', 'Data hotel disimpan.');

    $hotel = $this->hotel->refresh();
    expect($hotel->only(['name', 'description', 'address', 'email', 'reservation_email', 'phone', 'mobile_phone', 'staff_whatsapp_number', 'maps_url', 'offers_pickup', 'is_active']))
        ->toBe([
            'name' => 'Hotel Satu Baru', 'description' => "Baris satu.\nBaris dua.", 'address' => "Jl. Contoh 2\nPurwokerto",
            'email' => 'halo@satu.test', 'reservation_email' => 'resv@satu.test, manajer@satu.test', 'phone' => '+62 281 123456',
            'mobile_phone' => '0812-3456-7890', 'staff_whatsapp_number' => '0813 1111 2222', 'maps_url' => 'https://maps.google.com/?q=satu',
            'offers_pickup' => false, 'is_active' => true,
        ])
        ->and($hotel->social_links)->toBe([
            'facebook' => ['url' => 'https://facebook.com/hotelsatu', 'label' => null],
            'instagram' => ['url' => 'https://instagram.com/hotelsatu', 'label' => '@hotelsatu'],
        ])
        ->and($hotel->reservationRecipients())->toBe(['resv@satu.test', 'manajer@satu.test']);

    $entry = Activity::query()->inLog(HotelHistory::LOG)->forSubject($hotel)->sole();
    expect($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->getProperty('changes'))->toBe([
            'Nama: Hotel Satu → Hotel Satu Baru',
            'Email: info@satu.test → halo@satu.test',
            'Email reservasi: — → resv@satu.test, manajer@satu.test',
            'Telepon: (0281) 123456 → +62 281 123456',
            'WhatsApp petugas: — → 0813 1111 2222',
            'Deskripsi diubah',
            'Alamat diubah',
            'Tautan Google Maps diubah',
            'Media sosial diubah',
            'Penjemputan tidak lagi ditawarkan',
        ]);

    // Menyimpan lagi tanpa perubahan, termasuk baris baru CRLF dari browser, tidak menambah catatan.
    $this->actingAs($this->admin, 'staff')->put('/admin/hotels/'.$hotel->id, $form)->assertSessionHasNoErrors();
    expect(Activity::query()->inLog(HotelHistory::LOG)->forSubject($hotel)->count())->toBe(1);

    $this->actingAs($this->admin, 'staff')->get('/admin/hotels/'.$hotel->id.'/edit')
        ->assertSeeInOrder(['Riwayat perubahan', 'Data hotel diubah', 'Nama: Hotel Satu → Hotel Satu Baru', 'Penjemputan tidak lagi ditawarkan', 'Admin Utama']);

    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSee('halo@satu.test')
        ->assertSee('+62 281 123456')
        ->assertSee('@hotelsatu')
        ->assertSee('href="https://instagram.com/hotelsatu"', false)
        ->assertDontSee('twitter.com/hotelsatu', false);
});

it('mengisi formulir hotel dengan data sekarang dan menjaga isian tiap formulir', function (): void {
    $edit = '/admin/hotels/'.$this->hotel->id.'/edit';
    $pickup = 'name="offers_pickup" value="1" class="mt-0.5" checked';
    $active = 'name="is_active" value="1" class="mt-0.5" checked';

    $html = $this->actingAs($this->admin, 'staff')->get($edit)
        ->assertOk()
        ->assertSee('<title>Hotel Satu — Panel Admin</title>', false)
        ->assertSeeInOrder(['id="sosial-facebook"', 'value="https://facebook.com/hotelsatu"', 'id="sosial-instagram"',
            'id="sosial-twitter"', 'value="https://twitter.com/hotelsatu"', 'value="hotelsatu"', 'id="sosial-youtube"'], false)
        ->assertSee($pickup, false)
        ->assertSee($active, false)
        ->assertSeeInOrder(['satu.dominicgroups.test', 'Utama', 'Ya, hapus satu.dominicgroups.test'])
        ->assertDontSee('Jadikan utama')
        ->assertSee('<input type="checkbox" name="primary" value="1"', false)
        ->assertSee('<input id="logo" name="logo" type="file"', false)
        ->assertSee('<input id="photo" name="photo" type="file"', false)
        ->assertSee('Belum ada perubahan yang tercatat untuk hotel ini.')
        ->getContent();
    // Port APP_URL ikut di alamat situs hotel saat tes.
    expect($html)->toMatch('~href="http://satu\.dominicgroups\.test(:\d+)?" target="_blank" rel="noopener" class="admin-link text-sm">Buka situs</a>~');

    // Galat di formulir domain tidak mengubah kotak centang formulir hotel.
    $this->actingAs($this->admin, 'staff')->from($edit)->followingRedirects()
        ->post('/admin/hotels/'.$this->hotel->id.'/domains', ['form' => 'domain', 'host' => 'bukan domain'])
        ->assertSee('Tulis nama domainnya saja')
        ->assertSee('value="bukan domain"', false)
        ->assertSee($pickup, false)
        ->assertSee($active, false);

    // Galat di formulir hotel menampilkan isian yang tadi dikirim, termasuk kotak yang dilepas.
    $this->actingAs($this->admin, 'staff')->from($edit)->followingRedirects()
        ->put('/admin/hotels/'.$this->hotel->id, hotelForm($this->hotel, ['name' => '', 'phone' => '0281 999 888', 'offers_pickup' => null]))
        ->assertSee('Nama hotel wajib diisi.')
        ->assertSee('value="0281 999 888"', false)
        ->assertDontSee($pickup, false)
        ->assertSee($active, false)
        ->assertDontSee('value="bukan domain"', false);
});

it('menolak isian hotel yang tidak sah', function (): void {
    $phoneRule = ' tidak sah. Tulis 8 sampai 15 angka, boleh dengan spasi, tanda hubung, titik, kurung, atau awalan +.';
    $httpRule = ' harus berupa alamat web yang diawali https://.';
    // Alamat email sah yang lebih panjang dari 150 karakter.
    $longDomain = str_repeat('b', 60).'.'.str_repeat('c', 60).'.'.str_repeat('d', 20).'.test';

    foreach ([
        [['name' => ''], 'name', 'Nama hotel wajib diisi.'],
        [['name' => str_repeat('a', 151)], 'name', 'Nama hotel paling banyak 150 karakter.'],
        [['description' => str_repeat('a', 2001)], 'description', 'Deskripsi paling banyak 2000 karakter.'],
        [['address' => str_repeat('a', 501)], 'address', 'Alamat paling banyak 500 karakter.'],
        [['email' => 'bukan-email'], 'email', 'Email harus berupa alamat email yang benar.'],
        [['email' => 'info@'.$longDomain], 'email', 'Email paling banyak 150 karakter.'],
        [['reservation_email' => 'resv@satu.test; bukan-email'], 'reservation_email', 'Email reservasi berisi alamat yang tidak sah: bukan-email. Pisahkan beberapa alamat dengan koma.'],
        [['reservation_email' => 'resv@'.$longDomain], 'reservation_email', 'Email reservasi paling banyak 150 karakter.'],
        [['phone' => 'nol delapan'], 'phone', 'Telepon'.$phoneRule],
        [['phone' => '0281 123'], 'phone', 'Telepon'.$phoneRule],
        [['phone' => '0281'.str_repeat(' ', 30).'123456'], 'phone', 'Telepon paling banyak 30 karakter.'],
        [['mobile_phone' => '0812 3456 7890 1234'], 'mobile_phone', 'Ponsel'.$phoneRule],
        [['staff_whatsapp_number' => '0812-3456-78x'], 'staff_whatsapp_number', 'WhatsApp petugas'.$phoneRule],
        [['maps_url' => 'javascript:alert(1)'], 'maps_url', 'Tautan Google Maps'.$httpRule],
        [['maps_url' => 'ftp://maps.example.test/satu'], 'maps_url', 'Tautan Google Maps'.$httpRule],
        [['maps_url' => 'https://maps.google.com/?q='.str_repeat('a', 2000)], 'maps_url', 'Tautan Google Maps paling banyak 2000 karakter.'],
        [['social' => ['facebook' => ['url' => 'javascript:alert(1)', 'label' => '']]], 'social.facebook.url', 'Alamat Facebook'.$httpRule],
        [['social' => ['facebook' => ['url' => 'ftp://facebook.com/hotelsatu', 'label' => '']]], 'social.facebook.url', 'Alamat Facebook'.$httpRule],
        [['social' => ['twitter' => ['url' => 'https://twitter.com/'.str_repeat('a', 240), 'label' => '']]], 'social.twitter.url', 'Alamat Twitter (X) paling banyak 255 karakter.'],
        [['social' => ['instagram' => ['url' => '', 'label' => '@hotelsatu']]], 'social.instagram.url', 'Isi alamat Instagram bila labelnya diisi.'],
        [['social' => ['youtube' => ['url' => 'https://youtube.com/@satu', 'label' => str_repeat('a', 51)]]], 'social.youtube.label', 'Label YouTube paling banyak 50 karakter.'],
        [['social' => ['tiktok' => ['url' => 'https://tiktok.com/@satu', 'label' => '']]], 'social', 'Media sosial harus berupa daftar pilihan.'],
        [['social' => ['facebook' => 'https://facebook.com/hotelsatu']], 'social.facebook', 'Media sosial harus berupa daftar pilihan.'],
        [['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')], 'logo', 'Berkas itu bukan gambar.'],
        [['photo' => UploadedFile::fake()->image('besar.jpg', 5001, 10)], 'photo', 'Setiap gambar paling besar 5000 × 5000 piksel.'],
    ] as [$overrides, $field, $message]) {
        $this->actingAs($this->admin, 'staff')->put('/admin/hotels/'.$this->hotel->id, hotelForm($this->hotel, $overrides))
            ->assertSessionHasErrors([$field => $message]);
    }

    // Hotel tanpa domain belum bisa diaktifkan.
    $new = Hotel::factory()->inactive()->create(['name' => 'Hotel Baru']);
    $this->actingAs($this->admin, 'staff')->put('/admin/hotels/'.$new->id, hotelForm($new, ['is_active' => '1']))
        ->assertSessionHasErrors(['is_active' => 'Tambahkan domain dulu sebelum mengaktifkan hotel.']);

    expect($this->hotel->fresh()?->name)->toBe('Hotel Satu')
        ->and($new->fresh()?->is_active)->toBeFalse()
        ->and(Activity::query()->inLog(HotelHistory::LOG)->count())->toBe(0);
});

it('mengganti dan menghapus logo serta foto utama', function (): void {
    $url = '/admin/hotels/'.$this->hotel->id;

    $this->actingAs($this->admin, 'staff')->put($url, hotelForm($this->hotel, [
        'logo' => UploadedFile::fake()->image('logo-satu.png', 300, 120),
        'photo' => UploadedFile::fake()->image('depan.jpg', 800, 600),
    ]))->assertSessionHasNoErrors();
    expect($this->hotel->fresh()?->getFirstMedia(Hotel::LOGO)?->name)->toBe('logo-satu')
        ->and($this->hotel->fresh()?->getFirstMedia(Hotel::PHOTO)?->name)->toBe('depan');

    $this->actingAs($this->admin, 'staff')->get($url.'/edit')
        ->assertSee('alt="Logo saat ini"', false)
        ->assertSee('alt="Foto utama saat ini"', false)
        ->assertSee('Ganti logo')
        ->assertSee('name="remove_photo"', false);

    // Logo diganti, foto utama dihapus.
    $this->actingAs($this->admin, 'staff')->put($url, hotelForm($this->hotel, [
        'logo' => UploadedFile::fake()->image('logo-baru.png', 300, 120),
        'remove_photo' => '1',
    ]))->assertSessionHasNoErrors();

    $hotel = $this->hotel->fresh();
    expect($hotel?->getMedia(Hotel::LOGO)->pluck('name')->all())->toBe(['logo-baru'])
        ->and($hotel?->getMedia(Hotel::PHOTO))->toBeEmpty()
        ->and(Activity::query()->inLog(HotelHistory::LOG)->orderBy('id')->get()->map(fn (Activity $entry): mixed => $entry->getProperty('changes'))->all())
        ->toBe([['Logo ditambahkan', 'Foto utama ditambahkan'], ['Logo diganti', 'Foto utama dihapus']]);

    // Riwayat menampilkan catatan terbaru lebih dulu.
    $this->actingAs($this->admin, 'staff')->get($url.'/edit')->assertSeeInOrder(['Riwayat perubahan', 'Logo diganti', 'Logo ditambahkan']);

    $this->get('http://satu.dominicgroups.test/')->assertOk()->assertSee('logo-baru', false);
});

it('menyembunyikan hotel nonaktif dari tamu dan staf hotelnya', function (): void {
    Hotel::factory()->withDomain('dua.dominicgroups.test')->create(['name' => 'Hotel Dua']);
    Permissions::ensure(['bookings.manage']);
    $staff = Staff::factory()->create();
    $staff->givePermissionTo('bookings.manage');
    $staff->hotels()->attach($this->hotel);
    $this->get('http://dominicgroups.test/')->assertOk()->assertSee('Hotel Satu');

    $this->actingAs($this->admin, 'staff')->put('/admin/hotels/'.$this->hotel->id, hotelForm($this->hotel, ['is_active' => null]))
        ->assertSessionHasNoErrors();

    expect($this->hotel->fresh()?->is_active)->toBeFalse()
        ->and(Activity::query()->inLog(HotelHistory::LOG)->sole()->getProperty('changes'))->toBe(['Dinonaktifkan']);
    $this->get('http://satu.dominicgroups.test/')->assertNotFound();
    $this->get('http://dominicgroups.test/')->assertOk()->assertDontSee('Hotel Satu')->assertSee('Hotel Dua');
    $this->actingAs($staff, 'staff')->get('/admin/bookings')->assertForbidden();

    // Super admin tetap bisa membukanya, dan mengaktifkannya lagi.
    $this->actingAs($this->admin, 'staff')->put('/admin/active-hotel', ['hotel_id' => $this->hotel->id])->assertRedirect(route('admin.dashboard'));
    $this->actingAs($this->admin, 'staff')->put('/admin/hotels/'.$this->hotel->id, hotelForm($this->hotel, ['is_active' => '1']))
        ->assertSessionHasNoErrors();
    $this->get('http://satu.dominicgroups.test/')->assertOk();
    $this->actingAs($staff, 'staff')->get('/admin/bookings')->assertOk();
});

it('mencatat pelaku perubahan hotel yang diberikan, bukan staf yang sedang masuk', function (): void {
    $actor = Staff::factory()->create();
    $this->actingAs($this->admin, 'staff');

    app(HotelHistory::class)->record($this->hotel, HotelEvent::Updated, $actor, ['Diaktifkan']);

    $entry = Activity::query()->inLog(HotelHistory::LOG)->sole();
    expect($entry->causer_id)->toBe($actor->id)
        ->and($entry->subject_id)->toBe($this->hotel->id)
        ->and($entry->event)->toBe('updated')
        ->and($entry->getProperty('changes'))->toBe(['Diaktifkan']);
});

it('menjawab 404 untuk hotel yang tidak ada atau sudah dihapus', function (): void {
    $deleted = Hotel::factory()->create(['code' => 'LAMA']);
    $deleted->delete();

    foreach ([$deleted->id, 99999] as $id) {
        $this->actingAs($this->admin, 'staff')->get('/admin/hotels/'.$id.'/edit')->assertNotFound();
        $this->actingAs($this->admin, 'staff')->put('/admin/hotels/'.$id, ['name' => 'Coba'])->assertNotFound();
        $this->actingAs($this->admin, 'staff')->post('/admin/hotels/'.$id.'/domains', ['host' => 'coba.dominicgroups.test'])->assertNotFound();
    }

    expect(Activity::query()->inLog(HotelHistory::LOG)->count())->toBe(0);
});
