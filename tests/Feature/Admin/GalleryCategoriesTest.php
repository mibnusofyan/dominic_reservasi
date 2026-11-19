<?php

declare(strict_types=1);

use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost', 'dominicgroups.test']]);
    Storage::fake('public');
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['code' => 'DM', 'name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);

    Permission::findOrCreate('gallery.manage', 'staff');
    Role::findOrCreate('staf-galeri', 'staff')->syncPermissions(['gallery.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-galeri');
    $this->staff->hotels()->attach($this->hotel);
    $this->gallery = 'http://localhost/admin/gallery';
    $this->categories = 'http://localhost/admin/gallery/categories';
});

/**
 * Nama kategori sekelompok menurut urutan tampil.
 *
 * @return list<string>
 */
function categoryOrder(Hotel $hotel, ?GalleryCategory $parent = null): array
{
    $query = GalleryCategory::query()->where('hotel_id', $hotel->id);

    return ($parent === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parent->id))
        ->orderBy('sort_order')->orderBy('id')->pluck('name')->all();
}

it('menampilkan kategori utama dengan subkategori dan jumlah fotonya', function (): void {
    $kamar = galleryCategory($this->hotel, 'Kamar', 2);
    $suite = galleryCategory($this->hotel, 'Suite', 1, $kamar);
    galleryCategory($this->hotel, 'Deluxe', 2, $kamar);
    galleryCategory($this->hotel, 'Restoran', 1);
    galleryCategory($this->other, 'Galeri hotel lain', 1);
    galleryPhoto($kamar, 'Lorong', 1, image: false);
    galleryPhoto($suite, 'Suite depan', 1, image: false);
    galleryPhoto($suite, 'Suite kamar mandi', 2, image: false);

    $page = $this->actingAs($this->staff, 'staff')->get($this->gallery)
        ->assertOk()
        ->assertSee('<title>Galeri — Panel Admin</title>', false)
        ->assertSeeInOrder(['Restoran', 'Belum tampil di situs', 'Kamar', '1 foto · 2 subkategori · 3 foto seluruhnya', 'Suite', '2 foto', 'Deluxe', '0 foto', 'Kosong'])
        ->assertDontSee('Galeri hotel lain')
        ->assertSee('<option value="'.$kamar->id.'" >Subkategori dari Kamar</option>', false)
        ->assertDontSee('Subkategori dari Suite')
        ->getContent();

    // Lencana hanya pada kategori utama yang belum punya foto sama sekali, dan pada subkategori yang kosong.
    expect(substr_count((string) $page, 'Belum tampil di situs'))->toBe(1)
        ->and(substr_count((string) $page, 'Kosong'))->toBe(1);
});

it('menambah kategori utama dan subkategori di akhir urutan saudaranya', function (): void {
    $kamar = galleryCategory($this->hotel, 'Kamar', 4);
    galleryCategory($this->hotel, 'Suite', 7, $kamar);
    galleryCategory($this->other, 'Milik hotel lain', 9);

    $response = $this->actingAs($this->staff, 'staff')->post($this->categories, ['form' => 'create', 'name' => 'Kolam renang']);
    $kolam = GalleryCategory::query()->where('name', 'Kolam renang')->sole();
    $response->assertRedirect($this->categories.'/'.$kolam->id)
        ->assertSessionHas('status', 'Kategori "Kolam renang" ditambahkan. Unggah fotonya di bawah.');
    expect([$kolam->hotel_id, $kolam->parent_id, $kolam->sort_order])->toBe([$this->hotel->id, null, 5]);

    $this->actingAs($this->staff, 'staff')->post($this->categories, ['name' => 'Deluxe', 'parent_id' => (string) $kamar->id]);
    $deluxe = GalleryCategory::query()->where('name', 'Deluxe')->sole();
    expect([$deluxe->parent_id, $deluxe->sort_order])->toBe([$kamar->id, 8]);

    // Induk harus kategori utama hotel ini, jadi galeri tetap dua tingkat.
    $suite = GalleryCategory::query()->where('name', 'Suite')->sole();
    $foreign = GalleryCategory::query()->where('name', 'Milik hotel lain')->sole();
    $this->actingAs($this->staff, 'staff')->post($this->categories, ['name' => 'Cucu', 'parent_id' => (string) $suite->id])
        ->assertSessionHasErrorsIn('create', ['parent_id' => 'Pilih kategori utama milik hotel ini.']);
    $this->actingAs($this->staff, 'staff')->post($this->categories, ['name' => 'Asing', 'parent_id' => (string) $foreign->id])
        ->assertSessionHasErrorsIn('create', ['parent_id' => 'Pilih kategori utama milik hotel ini.']);
    $this->actingAs($this->staff, 'staff')->post($this->categories, ['name' => ''])->assertSessionHasErrorsIn('create', ['name' => 'Nama wajib diisi.']);
    $this->actingAs($this->staff, 'staff')->post($this->categories, ['name' => str_repeat('a', 101)])
        ->assertSessionHasErrorsIn('create', ['name' => 'Nama paling banyak 100 karakter.']);

    expect(GalleryCategory::query()->where('hotel_id', $this->hotel->id)->count())->toBe(4);
});

it('menampilkan galat formulir kategori di halamannya', function (): void {
    $kamar = galleryCategory($this->hotel, 'Kamar', 1);
    $suite = galleryCategory($this->hotel, 'Suite', 1, $kamar);
    $page = $this->categories.'/'.$suite->id;

    $this->actingAs($this->staff, 'staff')->from($this->gallery)
        ->post($this->categories, ['form' => 'create', 'name' => 'Cucu', 'parent_id' => (string) $suite->id])
        ->assertRedirect($this->gallery);
    $this->actingAs($this->staff, 'staff')->get($this->gallery)
        ->assertSee('<p id="new-parent-error" class="mt-2 text-sm text-red-700">Pilih kategori utama milik hotel ini.</p>', false)
        ->assertSee('aria-invalid="true" aria-describedby="new-parent-error"', false)
        ->assertSee('value="Cucu"', false);

    // Pilihan induk yang sah tetap terpilih saat isian lain salah.
    $this->actingAs($this->staff, 'staff')->from($this->gallery)
        ->post($this->categories, ['form' => 'create', 'name' => '', 'parent_id' => (string) $kamar->id])
        ->assertRedirect($this->gallery);
    $this->actingAs($this->staff, 'staff')->get($this->gallery)
        ->assertSee('<p id="new-category-error" class="mt-2 text-sm text-red-700">Nama wajib diisi.</p>', false)
        ->assertSee('<option value="'.$kamar->id.'" selected>Subkategori dari Kamar</option>', false);

    $this->actingAs($this->staff, 'staff')->get($page)->assertSee('<option value="'.$kamar->id.'" selected>Subkategori dari Kamar</option>', false);
    $this->actingAs($this->staff, 'staff')->from($page)->put($page, ['name' => '', 'parent_id' => (string) $suite->id])->assertRedirect($page);
    $this->actingAs($this->staff, 'staff')->get($page)
        ->assertSee('<p id="name-error" class="mt-1 text-sm text-red-700">Nama wajib diisi.</p>', false)
        ->assertSee('<p id="parent_id-error" class="mt-1 text-sm text-red-700">Pilih kategori utama milik hotel ini.</p>', false)
        ->assertSee('aria-invalid="true" aria-describedby="parent_id-error"', false);
    expect($suite->fresh()?->name)->toBe('Suite');
});

it('mengganti nama dan memindahkan subkategori ke kategori utama lain', function (): void {
    $kamar = galleryCategory($this->hotel, 'Kamar', 1);
    $restoran = galleryCategory($this->hotel, 'Restoran', 2);
    $suite = galleryCategory($this->hotel, 'Suite', 1, $kamar);
    galleryCategory($this->hotel, 'Teras', 3, $restoran);
    galleryCategory($this->other, 'Milik hotel lain', 1);

    // Ganti nama saja tidak mengubah urutan.
    $this->actingAs($this->staff, 'staff')->put($this->categories.'/'.$kamar->id, ['name' => 'Kamar tidur', 'parent_id' => '']);
    expect($kamar->fresh()?->only(['name', 'sort_order']))->toBe(['name' => 'Kamar tidur', 'sort_order' => 1]);

    $this->actingAs($this->staff, 'staff')->put($this->categories.'/'.$suite->id, ['name' => 'Suite keluarga', 'parent_id' => (string) $restoran->id])
        ->assertRedirect($this->categories.'/'.$suite->id)->assertSessionHas('status', 'Kategori disimpan.');
    $suite->refresh();
    expect([$suite->name, $suite->parent_id, $suite->sort_order])->toBe(['Suite keluarga', $restoran->id, 4]);

    // Menjadi kategori utama, di akhir urutan kategori utama.
    $this->actingAs($this->staff, 'staff')->put($this->categories.'/'.$suite->id, ['name' => 'Suite keluarga', 'parent_id' => '']);
    expect(categoryOrder($this->hotel))->toBe(['Kamar tidur', 'Restoran', 'Suite keluarga']);

    // Kategori yang punya subkategori tetap kategori utama, dan tidak bisa menjadi subkategori dirinya sendiri.
    $this->actingAs($this->staff, 'staff')->put($this->categories.'/'.$restoran->id, ['name' => 'Restoran', 'parent_id' => (string) $kamar->id])
        ->assertSessionHasErrors(['parent_id' => 'Kategori yang punya subkategori tidak bisa dijadikan subkategori.']);
    $this->actingAs($this->staff, 'staff')->put($this->categories.'/'.$kamar->id, ['name' => 'Kamar', 'parent_id' => (string) $kamar->id])
        ->assertSessionHasErrors(['parent_id' => 'Kategori tidak bisa menjadi subkategori dirinya sendiri.']);
    expect($restoran->fresh()?->parent_id)->toBeNull();

    // Isian induk tidak bisa diubah untuk kategori yang punya subkategori. Pilihan induk hanya kategori utama lain di hotel ini.
    $this->actingAs($this->staff, 'staff')->get($this->categories.'/'.$restoran->id)
        ->assertSee('Kategori ini punya subkategori, jadi tetap kategori utama.')
        ->assertSee('disabled aria-describedby="parent_id-hint"', false)
        ->assertSeeInOrder(['Subkategori dari Kamar tidur', 'Subkategori dari Suite keluarga'])
        ->assertDontSee('Subkategori dari Restoran')
        ->assertDontSee('Subkategori dari Teras')
        ->assertDontSee('Milik hotel lain');
});

it('memindahkan urutan kategori di antara saudaranya', function (): void {
    $a = galleryCategory($this->hotel, 'A', 1);
    $b = galleryCategory($this->hotel, 'B', 2);
    $a1 = galleryCategory($this->hotel, 'A1', 1, $a);
    $a2 = galleryCategory($this->hotel, 'A2', 2, $a);
    $foreign = galleryCategory($this->other, 'Milik hotel lain', 1);
    $move = fn (GalleryCategory $category, string $direction) => $this->actingAs($this->staff, 'staff')
        ->post($this->categories.'/'.$category->id.'/move', ['direction' => $direction]);

    $move($b, 'up')->assertRedirect($this->gallery);
    $move($a2, 'up')->assertRedirect($this->gallery);
    expect(categoryOrder($this->hotel))->toBe(['B', 'A'])
        ->and(categoryOrder($this->hotel, $a))->toBe(['A2', 'A1']);

    // Di ujung urutan saudaranya tidak ada yang berubah, dan kembali tanpa galat.
    $move($b, 'up')->assertRedirect($this->gallery);
    $move($a1, 'down')->assertRedirect($this->gallery);
    expect(categoryOrder($this->hotel))->toBe(['B', 'A'])
        ->and(categoryOrder($this->hotel, $a))->toBe(['A2', 'A1'])
        ->and($foreign->fresh()?->sort_order)->toBe(1);
});

it('hanya menghapus kategori yang kosong', function (): void {
    $kamar = galleryCategory($this->hotel, 'Kamar', 1);
    $suite = galleryCategory($this->hotel, 'Suite', 1, $kamar);
    $kosong = galleryCategory($this->hotel, 'Kosong', 2);
    galleryPhoto($suite, 'Suite depan', 1, image: false);

    $this->actingAs($this->staff, 'staff')->get($this->categories.'/'.$kosong->id)->assertSee('Ya, hapus kategori');
    $this->actingAs($this->staff, 'staff')->delete($this->categories.'/'.$kosong->id)
        ->assertRedirect($this->gallery)->assertSessionHas('status', 'Kategori "Kosong" dihapus.');

    $this->actingAs($this->staff, 'staff')->get($this->categories.'/'.$kamar->id)->assertDontSee('Ya, hapus kategori');
    $this->actingAs($this->staff, 'staff')->get($this->categories.'/'.$suite->id)->assertDontSee('Ya, hapus kategori');
    $this->actingAs($this->staff, 'staff')->delete($this->categories.'/'.$kamar->id)
        ->assertSessionHas('error', 'Kategori ini masih berisi 0 foto dan 1 subkategori. Pindahkan atau hapus isinya dulu.');
    $this->actingAs($this->staff, 'staff')->delete($this->categories.'/'.$suite->id)
        ->assertSessionHas('error', 'Kategori ini masih berisi 1 foto dan 0 subkategori. Pindahkan atau hapus isinya dulu.');

    expect(categoryOrder($this->hotel))->toBe(['Kamar'])
        ->and(GalleryItem::query()->count())->toBe(1);
});

it('perubahan kategori langsung tampil di situs', function (): void {
    $kamar = galleryCategory($this->hotel, 'Kamar', 1);
    $restoran = galleryCategory($this->hotel, 'Restoran', 2);
    $suite = galleryCategory($this->hotel, 'Suite', 1, $kamar);
    galleryPhoto($kamar, 'Lorong', 1);
    galleryPhoto($restoran, 'Meja', 1);
    galleryPhoto($suite, 'Suite depan', 1);

    $this->get('http://satu.dominicgroups.test/facilities')->assertSeeInOrder(['Kamar', '2 foto', 'Restoran', '1 foto']);
    $this->get('http://satu.dominicgroups.test/gallery/'.$kamar->urlKey())->assertSee('id="sub-'.$suite->id.'"', false)->assertSee('suite-depan-thumb.webp');

    // Subkategori pindah ke Restoran, dan Restoran naik ke depan.
    $this->actingAs($this->staff, 'staff')->put($this->categories.'/'.$suite->id, ['name' => 'Suite', 'parent_id' => (string) $restoran->id]);
    $this->actingAs($this->staff, 'staff')->post($this->categories.'/'.$restoran->id.'/move', ['direction' => 'up']);

    $this->get('http://satu.dominicgroups.test/facilities')->assertSeeInOrder(['Restoran', '2 foto', 'Kamar', '1 foto']);
    $this->get('http://satu.dominicgroups.test/gallery/'.$kamar->urlKey())->assertDontSee('id="sub-'.$suite->id.'"', false);
    $this->get('http://satu.dominicgroups.test/gallery/'.$restoran->urlKey())->assertSee('id="sub-'.$suite->id.'"', false);
});

it('hanya untuk kategori hotel aktif, oleh staf yang punya hak galeri', function (): void {
    $foreign = galleryCategory($this->other, 'Galeri hotel lain', 1);
    $url = $this->categories.'/'.$foreign->id;

    $this->actingAs($this->staff, 'staff')->get($url)->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put($url, ['name' => 'Diambil'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($url.'/move', ['direction' => 'up'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete($url)->assertNotFound();
    expect($foreign->fresh()?->name)->toBe('Galeri hotel lain');

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get($this->gallery)->assertForbidden();
    $this->actingAs($plain, 'staff')->post($this->categories, ['name' => 'Baru'])->assertForbidden();
    $this->actingAs($plain, 'staff')->get('http://localhost/admin')->assertDontSee('href="'.$this->gallery.'"', false);
    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin')->assertSee('href="'.$this->gallery.'"', false);
});
