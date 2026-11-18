<?php

declare(strict_types=1);

use App\Domain\Catalog\CatalogItem;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

dataset('modul', [
    'fasilitas' => ['facilities', Facility::class, 'Fasilitas', 'fasilitas'],
    'paket' => ['packages', Package::class, 'Paket', 'paket'],
    'promo' => ['promos', Promo::class, 'Promo', 'promo'],
]);

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost', 'dominicgroups.test']]);
    Storage::fake('public');
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['code' => 'DM', 'name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);

    foreach (['facilities', 'packages', 'promos'] as $module) {
        Permission::findOrCreate($module.'.manage', 'staff');
    }
    Role::findOrCreate('staf-konten', 'staff')->syncPermissions(['facilities.manage', 'packages.manage', 'promos.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-konten');
    $this->staff->hotels()->attach($this->hotel);
});

/**
 * @param  class-string<CatalogItem>  $model
 */
function catalogItem(string $model, Hotel $hotel, string $name, int $order, bool $image = false): CatalogItem
{
    $item = $model::query()->create(['hotel_id' => $hotel->id, 'name' => $name, 'description' => 'Tentang '.$name, 'sort_order' => $order]);
    if ($image) {
        $item->addMedia(UploadedFile::fake()->image(Str::slug($name).'.jpg', 40, 30))->toMediaCollection('image');
    }

    return $item;
}

/**
 * Nama isi sebuah hotel menurut urutan tampil.
 *
 * @param  class-string<CatalogItem>  $model
 * @return list<string>
 */
function catalogNames(string $model, Hotel $hotel): array
{
    return $model::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->pluck('name')->all();
}

it('menampilkan isi hotel aktif menurut urutan tampil', function (string $module, string $model, string $plural, string $singular): void {
    catalogItem($model, $this->hotel, 'Kedua', 2, image: true);
    catalogItem($model, $this->hotel, 'Pertama', 1);
    catalogItem($model, $this->other, 'Milik hotel lain', 1);

    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin/'.$module)
        ->assertOk()
        ->assertSee('<title>'.$plural.' — Panel Admin</title>', false)
        ->assertSeeInOrder(['Pertama', 'Tanpa gambar', 'Tentang Pertama', 'Kedua', 'kedua-thumb.webp'], false)
        ->assertDontSee('Milik hotel lain')
        ->assertSee('Tambah '.$singular)
        ->assertSee('<span class="sr-only">Naikkan Kedua</span>', false);
})->with('modul');

it('menambah di akhir urutan, dengan gambar, lalu tampil di situs', function (string $module, string $model, string $plural, string $singular): void {
    catalogItem($model, $this->hotel, 'Lama', 4);
    catalogItem($model, $this->other, 'Milik hotel lain', 9);

    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin/'.$module.'/create')->assertOk()->assertSee(ucfirst($singular).' baru');
    $this->actingAs($this->staff, 'staff')->post('http://localhost/admin/'.$module, [
        'name' => 'Kolam renang',
        'description' => "Buka setiap hari.\nHanya untuk tamu.",
        'image' => UploadedFile::fake()->image('kolam.jpg', 800, 600),
    ])->assertRedirect('http://localhost/admin/'.$module)->assertSessionHas('status', ucfirst($singular).' ditambahkan.');

    $item = $model::query()->where('name', 'Kolam renang')->sole();
    expect([$item->hotel_id, $item->description, $item->sort_order])->toBe([$this->hotel->id, "Buka setiap hari.\nHanya untuk tamu.", 5])
        ->and($item->getFirstMedia('image')?->name)->toBe('kolam');

    $this->get('http://satu.dominicgroups.test/'.$module)
        ->assertOk()
        ->assertSeeInOrder(['Lama', 'Kolam renang', 'Buka setiap hari.'])
        ->assertSee('kolam-thumb.webp');

    // Gambar boleh dikosongkan.
    $this->actingAs($this->staff, 'staff')->post('http://localhost/admin/'.$module, ['name' => 'Tanpa gambar'])->assertSessionHasNoErrors();
    expect($model::query()->where('name', 'Tanpa gambar')->sole()->getMedia('image'))->toHaveCount(0);
})->with('modul');

it('mengubah isi, mengganti gambar, dan menghapus gambarnya', function (string $module, string $model, string $plural, string $singular): void {
    $item = catalogItem($model, $this->hotel, 'Lama', 1, image: true);
    $old = $item->getFirstMedia('image');
    $url = 'http://localhost/admin/'.$module.'/'.$item->id;

    $this->actingAs($this->staff, 'staff')->get($url.'/edit')->assertOk()->assertSee('value="Lama"', false)->assertSee('Hapus gambar ini');
    $this->actingAs($this->staff, 'staff')->put($url, ['name' => 'Baru', 'description' => ''])
        ->assertRedirect($url.'/edit')->assertSessionHas('status', ucfirst($singular).' disimpan.');
    $item->refresh();
    expect([$item->name, $item->description, $item->getMedia('image')->modelKeys()])->toBe(['Baru', null, [$old?->id]]);

    $this->actingAs($this->staff, 'staff')->put($url, ['name' => 'Baru', 'image' => UploadedFile::fake()->image('ganti.jpg', 40, 30)]);
    expect($item->fresh()?->getMedia('image')->pluck('name')->all())->toBe(['ganti']);
    Storage::disk('public')->assertMissing($old?->getPathRelativeToRoot() ?? '');

    $replaced = $item->fresh()?->getFirstMedia('image');
    $this->actingAs($this->staff, 'staff')->put($url, ['name' => 'Baru', 'remove_image' => '1']);
    expect($item->fresh()?->getMedia('image'))->toHaveCount(0);
    Storage::disk('public')->assertMissing($replaced?->getPathRelativeToRoot() ?? '');
})->with('modul');

it('memindahkan urutan naik dan turun', function (string $module, string $model): void {
    $a = catalogItem($model, $this->hotel, 'A', 1);
    $b = catalogItem($model, $this->hotel, 'B', 2);
    $move = fn (CatalogItem $item, string $direction) => $this->actingAs($this->staff, 'staff')
        ->post('http://localhost/admin/'.$module.'/'.$item->id.'/move', ['direction' => $direction]);

    $move($b, 'up')->assertRedirect('http://localhost/admin/'.$module);
    expect(catalogNames($model, $this->hotel))->toBe(['B', 'A']);
    // Di ujung urutan tidak ada yang berubah, dan kembali tanpa galat.
    $move($b, 'up')->assertRedirect('http://localhost/admin/'.$module);
    $move($a, 'down')->assertRedirect('http://localhost/admin/'.$module);
    expect(catalogNames($model, $this->hotel))->toBe(['B', 'A']);
})->with('modul');

it('menghapus beserta gambarnya', function (string $module, string $model, string $plural, string $singular): void {
    $item = catalogItem($model, $this->hotel, 'Lama', 1, image: true);
    $path = $item->getFirstMedia('image')?->getPathRelativeToRoot() ?? '';

    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin/'.$module.'/'.$item->id.'/edit')->assertSee('Ya, hapus '.$singular);
    $this->actingAs($this->staff, 'staff')->delete('http://localhost/admin/'.$module.'/'.$item->id)
        ->assertRedirect('http://localhost/admin/'.$module)->assertSessionHas('status', ucfirst($singular).' dihapus.');

    expect($model::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
})->with('modul');

it('menolak isian yang tidak sah', function (string $module, string $model): void {
    $post = fn (array $form) => $this->actingAs($this->staff, 'staff')->post('http://localhost/admin/'.$module, $form);

    $post(['name' => ''])->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);
    $post(['name' => str_repeat('a', 101)])->assertSessionHasErrors(['name' => 'Nama paling banyak 100 karakter.']);
    $post(['name' => 'Panjang', 'description' => str_repeat('b', 2001)])->assertSessionHasErrors(['description' => 'Deskripsi paling banyak 2000 karakter.']);
    $post(['name' => 'Berkas', 'image' => UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf')])->assertSessionHasErrors(['image' => 'Berkas itu bukan gambar.']);

    expect($model::query()->count())->toBe(0);
})->with('modul');

it('hanya untuk isi hotel aktif, oleh staf yang punya hak modulnya', function (string $module, string $model, string $plural): void {
    $foreign = catalogItem($model, $this->other, 'Milik hotel lain', 1);
    $url = 'http://localhost/admin/'.$module.'/'.$foreign->id;

    $this->actingAs($this->staff, 'staff')->get($url.'/edit')->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put($url, ['name' => 'Diambil'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($url.'/move', ['direction' => 'up'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete($url)->assertNotFound();
    expect($foreign->fresh()?->name)->toBe('Milik hotel lain');

    // Staf yang hanya punya hak modul lain tidak bisa membuka modul ini, dan menunya tidak tampil.
    $others = array_values(array_diff(['facilities', 'packages', 'promos'], [$module]));
    Role::findOrCreate('staf-lain-'.$module, 'staff')->syncPermissions(array_map(fn (string $m): string => $m.'.manage', $others));
    $limited = Staff::factory()->create();
    $limited->assignRole('staf-lain-'.$module);
    $limited->hotels()->attach($this->hotel);

    $this->actingAs($limited, 'staff')->get('http://localhost/admin/'.$module)->assertForbidden();
    $this->actingAs($limited, 'staff')->post('http://localhost/admin/'.$module, ['name' => 'Baru'])->assertForbidden();
    $this->actingAs($limited, 'staff')->get('http://localhost/admin')->assertDontSee('href="http://localhost/admin/'.$module.'"', false);
    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin')->assertSee('href="http://localhost/admin/'.$module.'"', false);
})->with('modul');
