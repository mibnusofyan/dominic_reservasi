<?php

declare(strict_types=1);

use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use App\Http\Admin\Controllers\GalleryPhotoController;
use Illuminate\Http\UploadedFile;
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
    $this->kamar = galleryCategory($this->hotel, 'Kamar', 1);
    $this->categoryPage = 'http://localhost/admin/gallery/categories/'.$this->kamar->id;
    $this->photos = 'http://localhost/admin/gallery/photos';
});

/**
 * Judul foto sebuah kategori menurut urutan tampil.
 *
 * @return list<string>
 */
function photoTitles(GalleryCategory $category): array
{
    return GalleryItem::query()->where('gallery_category_id', $category->id)->orderBy('sort_order')->orderBy('id')->pluck('title')->all();
}

it('mengunggah beberapa foto ke akhir urutan kategori, dengan judul dari nama berkas', function (): void {
    galleryPhoto($this->kamar, 'Foto lama', 3);
    $suite = galleryCategory($this->hotel, 'Suite', 1, $this->kamar);
    galleryPhoto($suite, 'Di subkategori', 9);

    $this->actingAs($this->staff, 'staff')->post($this->categoryPage.'/photos', ['images' => [
        UploadedFile::fake()->image('kolam-renang_malam.jpg', 800, 600),
        UploadedFile::fake()->image('lobi.png', 800, 600),
    ]])->assertRedirect($this->categoryPage.'#foto')
        ->assertSessionHas('status', '2 foto ditambahkan. Judulnya diambil dari nama berkas; ubah bila perlu.');

    expect(photoTitles($this->kamar))->toBe(['Foto lama', 'Kolam renang malam', 'Lobi'])
        ->and(GalleryItem::query()->where('title', 'Lobi')->sole()->only(['hotel_id', 'sort_order']))->toBe(['hotel_id' => $this->hotel->id, 'sort_order' => 5]);
    $lobi = GalleryItem::query()->where('title', 'Lobi')->sole()->getFirstMedia('image');
    Storage::disk('public')->assertExists($lobi?->getPathRelativeToRoot() ?? '');

    $this->actingAs($this->staff, 'staff')->get($this->categoryPage)
        ->assertSeeInOrder(['Foto lama', 'Kolam renang malam', 'Lobi'])
        ->assertSee('lobi-thumb.webp')
        ->assertDontSee('Di subkategori');
    $this->get('http://satu.dominicgroups.test/gallery/'.$this->kamar->urlKey())->assertSee('lobi-thumb.webp');
});

it('menolak unggahan yang tidak sah dan membatasi jumlah foto per kategori', function (): void {
    $upload = fn (array $files) => $this->actingAs($this->staff, 'staff')->post($this->categoryPage.'/photos', ['images' => $files]);
    $image = fn (string $name = 'x.jpg') => UploadedFile::fake()->image($name, 10, 10);

    $upload([])->assertSessionHasErrorsIn('images', ['images' => 'Pilih paling sedikit satu foto.']);
    $upload([UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf')])->assertSessionHasErrorsIn('images', ['images.0' => 'Berkas itu bukan gambar.']);
    $upload(array_map(fn (int $n) => $image('foto-'.$n.'.jpg'), range(1, 11)))->assertSessionHasErrorsIn('images', ['images' => 'Paling banyak 10 foto sekali unggah.']);
    expect(photoTitles($this->kamar))->toBe([]);

    foreach (range(1, 58) as $number) {
        galleryPhoto($this->kamar, 'Foto '.$number, $number, image: false);
    }
    $upload([$image(), $image(), $image()])
        ->assertSessionHasErrorsIn('images', ['images' => 'Kategori ini tinggal punya tempat untuk 2 foto (paling banyak 60 per kategori).']);
    $upload([$image(), $image()])->assertSessionHasNoErrors();

    $upload([$image()])->assertSessionHas('error', 'Kategori ini sudah berisi 60 foto, batas paling banyak. Buat subkategori atau hapus foto lama dulu.');
    $this->actingAs($this->staff, 'staff')->get($this->categoryPage)
        ->assertSee('Kategori ini sudah berisi 60 foto, batas paling banyak.')
        ->assertDontSee('name="images[]"', false);
    expect(photoTitles($this->kamar))->toHaveCount(60);
});

it('mengubah judul, deskripsi, gambar, dan kategori foto', function (): void {
    $restoran = galleryCategory($this->hotel, 'Restoran', 2);
    galleryPhoto($restoran, 'Meja', 4, image: false);
    $foreign = galleryCategory($this->other, 'Galeri hotel lain', 1);
    $photo = galleryPhoto($this->kamar, 'Lama', 1);
    $old = $photo->getFirstMedia('image');
    $url = $this->photos.'/'.$photo->id;

    $this->actingAs($this->staff, 'staff')->get($url.'/edit')
        ->assertOk()
        ->assertSee('value="Lama"', false)
        ->assertSee('<option value="'.$this->kamar->id.'" selected>Kamar</option>', false)
        ->assertSee('<option value="'.$restoran->id.'" >Restoran</option>', false)
        ->assertDontSee('Galeri hotel lain')
        ->assertDontSee('Hapus gambar ini');

    $this->actingAs($this->staff, 'staff')
        ->put($url, ['title' => 'Kamar tampak depan', 'description' => 'Diambil pagi hari.', 'gallery_category_id' => (string) $this->kamar->id])
        ->assertRedirect($url.'/edit')->assertSessionHas('status', 'Foto disimpan.');
    $photo->refresh();
    expect([$photo->title, $photo->description, $photo->gallery_category_id, $photo->sort_order])->toBe(['Kamar tampak depan', 'Diambil pagi hari.', $this->kamar->id, 1]);

    // Pindah kategori ke akhir urutan kategori barunya, dan ganti gambar.
    $this->actingAs($this->staff, 'staff')->put($url, [
        'title' => 'Kamar tampak depan', 'gallery_category_id' => (string) $restoran->id, 'image' => UploadedFile::fake()->image('ganti.jpg', 40, 30),
    ]);
    $photo->refresh();
    expect([$photo->gallery_category_id, $photo->sort_order, $photo->description])->toBe([$restoran->id, 5, null])
        ->and($photo->getMedia('image')->pluck('name')->all())->toBe(['ganti']);
    Storage::disk('public')->assertMissing($old?->getPathRelativeToRoot() ?? '');

    $this->actingAs($this->staff, 'staff')->put($url, ['title' => 'X', 'gallery_category_id' => (string) $foreign->id])
        ->assertSessionHasErrors(['gallery_category_id' => 'Pilih kategori galeri milik hotel ini.']);
    $this->actingAs($this->staff, 'staff')->put($url, ['title' => '', 'gallery_category_id' => (string) $restoran->id])
        ->assertSessionHasErrors(['title' => 'Judul wajib diisi.']);
    $this->actingAs($this->staff, 'staff')->put($url, [
        'title' => str_repeat('a', 101), 'description' => str_repeat('b', 1001), 'gallery_category_id' => (string) $restoran->id,
        'image' => UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf'),
    ])->assertSessionHasErrors([
        'title' => 'Judul paling banyak 100 karakter.',
        'description' => 'Deskripsi paling banyak 1000 karakter.',
        'image' => 'Berkas itu bukan gambar.',
    ]);
    $photo->refresh();
    expect([$photo->title, $photo->gallery_category_id])->toBe(['Kamar tampak depan', $restoran->id])
        ->and($photo->getMedia('image')->pluck('name')->all())->toBe(['ganti']);
});

it('menampilkan galat unggahan dan formulir foto di halamannya', function (): void {
    $photo = galleryPhoto($this->kamar, 'Lama', 1, image: false);
    $edit = $this->photos.'/'.$photo->id.'/edit';

    $this->actingAs($this->staff, 'staff')->from($this->categoryPage)
        ->post($this->categoryPage.'/photos', ['images' => [UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf')]])
        ->assertRedirect($this->categoryPage);
    $this->actingAs($this->staff, 'staff')->get($this->categoryPage)
        ->assertSee('aria-describedby="images-hint images-error"', false)
        ->assertSee('<p class="text-sm text-red-700">Berkas itu bukan gambar.</p>', false);

    $this->actingAs($this->staff, 'staff')->from($edit)
        ->put($this->photos.'/'.$photo->id, ['title' => '', 'gallery_category_id' => '999999'])
        ->assertRedirect($edit);
    $this->actingAs($this->staff, 'staff')->get($edit)
        ->assertSee('<p id="title-error" class="mt-1 text-sm text-red-700">Judul wajib diisi.</p>', false)
        ->assertSee('aria-describedby="gallery_category_id-hint gallery_category_id-error"', false)
        ->assertSee('<p id="gallery_category_id-error" class="mt-1 text-sm text-red-700">Pilih kategori galeri milik hotel ini.</p>', false);
    expect($photo->fresh()?->title)->toBe('Lama');
});

it('memindahkan urutan foto di dalam kategorinya', function (): void {
    $a = galleryPhoto($this->kamar, 'A', 1, image: false);
    $b = galleryPhoto($this->kamar, 'B', 2, image: false);
    $elsewhere = galleryPhoto(galleryCategory($this->hotel, 'Restoran', 2), 'Di kategori lain', 5, image: false);
    $move = fn (GalleryItem $photo, string $direction) => $this->actingAs($this->staff, 'staff')
        ->post($this->photos.'/'.$photo->id.'/move', ['direction' => $direction]);

    $move($b, 'up')->assertRedirect($this->categoryPage.'#foto');
    expect(photoTitles($this->kamar))->toBe(['B', 'A']);
    $move($b, 'up')->assertRedirect($this->categoryPage.'#foto');
    $move($a, 'down')->assertRedirect($this->categoryPage.'#foto');
    expect(photoTitles($this->kamar))->toBe(['B', 'A'])
        ->and($elsewhere->fresh()?->sort_order)->toBe(5);
});

it('menghapus foto beserta gambarnya', function (): void {
    $photo = galleryPhoto($this->kamar, 'Lama', 1);
    $path = $photo->getFirstMedia('image')?->getPathRelativeToRoot() ?? '';

    $this->actingAs($this->staff, 'staff')->get($this->photos.'/'.$photo->id.'/edit')->assertSee('Ya, hapus foto');
    $this->actingAs($this->staff, 'staff')->delete($this->photos.'/'.$photo->id)
        ->assertRedirect($this->categoryPage.'#foto')->assertSessionHas('status', 'Foto dihapus.');

    expect(GalleryItem::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
});

it('hanya untuk foto hotel aktif, oleh staf yang punya hak galeri', function (): void {
    $foreignCategory = galleryCategory($this->other, 'Galeri hotel lain', 1);
    $foreign = galleryPhoto($foreignCategory, 'Foto hotel lain', 1, image: false);
    $url = $this->photos.'/'.$foreign->id;

    $this->actingAs($this->staff, 'staff')->post('http://localhost/admin/gallery/categories/'.$foreignCategory->id.'/photos', ['images' => [UploadedFile::fake()->image('x.jpg', 10, 10)]])
        ->assertNotFound();
    $this->actingAs($this->staff, 'staff')->get($url.'/edit')->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put($url, ['title' => 'Diambil', 'gallery_category_id' => (string) $this->kamar->id])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($url.'/move', ['direction' => 'up'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete($url)->assertNotFound();
    expect($foreign->fresh()?->title)->toBe('Foto hotel lain');

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->post($this->categoryPage.'/photos', ['images' => [UploadedFile::fake()->image('x.jpg', 10, 10)]])->assertForbidden();
    expect(photoTitles($this->kamar))->toBe([]);
});

it('membuat judul dari nama berkas', function (string $file, string $title): void {
    expect(GalleryPhotoController::titleFrom(UploadedFile::fake()->create($file, 1)))->toBe($title);
})->with([
    ['kolam-renang_malam.jpg', 'Kolam renang malam'],
    ['IMG_2041.JPG', 'IMG 2041'],
    ['---.png', 'Foto'],
    [str_repeat('a', 120).'.jpg', 'A'.str_repeat('a', 99)],
]);
