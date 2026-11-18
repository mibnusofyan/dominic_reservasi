<?php

declare(strict_types=1);

use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Hotel\Slider;
use App\Domain\Staff\Staff;
use App\Support\Gallery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost', 'dominicgroups.test']]);
    Storage::fake('public');
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['code' => 'DM', 'name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);

    Permission::findOrCreate('hotels.manage', 'staff');
    Role::findOrCreate('staf-konten', 'staff')->syncPermissions(['hotels.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-konten');
    $this->staff->hotels()->attach($this->hotel);
    $this->page = 'http://localhost/admin/home-content';
    $this->site = 'http://satu.dominicgroups.test/';
});

it('menampilkan slider, teks overview, dan judul bagian hotel aktif', function (): void {
    Slider::query()->create(['hotel_id' => $this->hotel->id, 'title' => ['id' => 'Selamat datang', 'en' => 'Welcome'], 'description' => ['id' => 'Di pusat kota'], 'sort_order' => 2]);
    Slider::query()->create(['hotel_id' => $this->hotel->id, 'title' => ['id' => 'Promo akhir tahun'], 'sort_order' => 1]);
    Slider::query()->create(['hotel_id' => $this->other->id, 'title' => ['id' => 'Slider hotel lain'], 'sort_order' => 1]);
    HotelContent::query()->create(['hotel_id' => $this->other->id, 'overview_title' => ['id' => 'Overview hotel lain']]);
    HotelContent::query()->create([
        'hotel_id' => $this->hotel->id,
        'overview_title' => ['id' => 'Sekilas hotel', 'en' => 'About us'],
        'overview_description' => ['id' => "Baris satu\nBaris dua"],
        'section_titles' => ['gallery' => ['id' => 'Foto pilihan']],
    ]);

    $this->actingAs($this->staff, 'staff')->get($this->page)
        ->assertOk()
        ->assertSee('<title>Konten beranda — Panel Admin</title>', false)
        ->assertSeeInOrder(['Promo akhir tahun', 'Judul bahasa Inggris belum diisi.', 'Selamat datang', 'Di pusat kota'])
        ->assertSee('Foto hotel')
        ->assertDontSee('Slider hotel lain')
        ->assertDontSee('Overview hotel lain')
        ->assertSee('value="Sekilas hotel"', false)
        ->assertSee('value="About us"', false)
        ->assertSee(">Baris satu\nBaris dua</textarea>", false)
        ->assertSee('placeholder="Galeri foto"', false)
        ->assertSee('placeholder="Photo gallery"', false)
        ->assertSee('value="Foto pilihan"', false)
        ->assertSee('Tambah slider');
});

it('menyimpan teks overview dan judul bagian tanpa isian kosong, lalu tampil di situs', function (): void {
    $category = GalleryCategory::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Lobi']);
    GalleryItem::query()->create(['hotel_id' => $this->hotel->id, 'gallery_category_id' => $category->id, 'title' => 'Lobi utama']);

    $this->actingAs($this->staff, 'staff')->put($this->page, [
        'overview_title' => ['id' => 'Sekilas Hotel Satu', 'en' => ''],
        'overview_description' => ['id' => "Dekat alun-alun.\nParkir luas.", 'en' => 'Near the town square.'],
        'section_titles' => ['gallery' => ['id' => 'Foto pilihan', 'en' => ''], 'review' => ['id' => '', 'en' => 'Guest stories'], 'news' => ['id' => '  ']],
    ])->assertRedirect($this->page)->assertSessionHas('status', 'Konten beranda disimpan.');

    $content = HotelContent::query()->sole();
    expect($content->hotel_id)->toBe($this->hotel->id)
        ->and($content->overview_title)->toBe(['id' => 'Sekilas Hotel Satu'])
        ->and($content->overview_description)->toBe(['id' => "Dekat alun-alun.\nParkir luas.", 'en' => 'Near the town square.'])
        ->and($content->section_titles)->toBe(['gallery' => ['id' => 'Foto pilihan'], 'review' => ['en' => 'Guest stories']]);

    $this->get($this->site)->assertSee('Sekilas Hotel Satu')->assertSee('Dekat alun-alun.')->assertSee('Foto pilihan');
    // Bahasa Inggris: judul overview memakai teks Indonesia, judul galeri memakai judul bawaan.
    $this->withSession(['locale' => 'en'])->get($this->site)
        ->assertSee('Sekilas Hotel Satu')->assertSee('Near the town square.')->assertSee('Photo gallery')->assertDontSee('Foto pilihan');

    // Mengosongkan semua isian menghapus teksnya.
    $this->actingAs($this->staff, 'staff')->put($this->page, ['overview_title' => ['id' => ''], 'section_titles' => ['gallery' => ['id' => '']]]);
    $content->refresh();
    expect([$content->overview_title, $content->overview_description, $content->section_titles])->toBe([null, null, null]);
});

it('menolak teks yang terlalu panjang', function (): void {
    $this->actingAs($this->staff, 'staff')->put($this->page, [
        'overview_title' => ['id' => str_repeat('a', 151)],
        'section_titles' => ['news' => ['en' => str_repeat('b', 81)]],
    ])->assertSessionHasErrors([
        'overview_title.id' => 'Judul overview (Indonesia) paling banyak 150 karakter.',
        'section_titles.news.en' => 'Judul "Berita dan acara terbaru" (Inggris) paling banyak 80 karakter.',
    ]);

    expect(HotelContent::query()->count())->toBe(0);
});

it('mengelola gambar overview, paling banyak dua', function (): void {
    // Konten hotel lain dibuat lebih dulu, jadi query tanpa batas hotel akan mengambilnya.
    $foreign = HotelContent::query()->create(['hotel_id' => $this->other->id]);
    $foreignImage = $foreign->addMedia(UploadedFile::fake()->image('asing.jpg', 10, 10))->toMediaCollection('overview');
    $images = $this->page.'/images';
    $upload = fn (int $count) => $this->actingAs($this->staff, 'staff')->post($images, [
        'images' => array_map(fn (int $n): UploadedFile => UploadedFile::fake()->image('overview-'.$n.'.jpg', 800, 600), range(1, $count)),
    ]);

    // Unggahan pertama membuat baris konten hotel yang belum punya.
    $upload(3)->assertSessionHasErrorsIn('images', ['images' => 'Paling banyak 2 gambar; sekarang sudah ada 0, jadi tambahkan paling banyak 2 gambar lagi.']);
    $upload(2)->assertRedirect($this->page.'#gambar-overview')->assertSessionHas('status', '2 gambar overview ditambahkan.');
    $content = HotelContent::query()->where('hotel_id', $this->hotel->id)->sole();
    expect(Gallery::images($content, 'overview')->pluck('name')->all())->toBe(['overview-1', 'overview-2']);

    $upload(1)->assertSessionHas('error', 'Sudah ada 2 gambar overview. Hapus salah satunya dulu sebelum menambah.');
    $this->actingAs($this->staff, 'staff')->get($this->page)
        ->assertSee('Sudah ada 2 gambar, batas paling banyak.')
        ->assertDontSee('Sampul');

    $first = Gallery::images($content, 'overview')->first();
    $this->actingAs($this->staff, 'staff')->post($images.'/'.$first->id.'/move', ['direction' => 'down'])->assertRedirect($this->page.'#gambar-overview');
    expect(Gallery::images($content, 'overview')->pluck('name')->all())->toBe(['overview-2', 'overview-1']);

    // Bagian overview di beranda, beserta gambarnya, baru tampil bila overview punya teks.
    $this->get($this->site)->assertDontSee('overview-2-thumb.webp');
    $this->actingAs($this->staff, 'staff')->put($this->page, ['overview_title' => ['id' => 'Sekilas hotel']]);
    $this->get($this->site)->assertSeeInOrder(['overview-2-thumb.webp', 'overview-1-thumb.webp']);

    $this->actingAs($this->staff, 'staff')->delete($images.'/'.$first->id)->assertSessionHas('status', 'Gambar overview dihapus.');
    expect(Gallery::images($content, 'overview')->pluck('name')->all())->toBe(['overview-2']);
    Storage::disk('public')->assertMissing($first->getPathRelativeToRoot());

    // Gambar konten hotel lain tidak bisa diubah lewat hotel ini.
    $this->actingAs($this->staff, 'staff')->delete($images.'/'.$foreignImage->id)->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($images.'/'.$foreignImage->id.'/move', ['direction' => 'up'])->assertNotFound();
    expect(Gallery::images($foreign, 'overview'))->toHaveCount(1);
});

it('hanya untuk staf yang punya hak hotel', function (): void {
    Permission::findOrCreate('rooms.manage', 'staff');
    Role::findOrCreate('staf-kamar', 'staff')->syncPermissions(['rooms.manage']);
    $roomsOnly = Staff::factory()->create();
    $roomsOnly->assignRole('staf-kamar');
    $roomsOnly->hotels()->attach($this->hotel);

    $this->actingAs($roomsOnly, 'staff')->get($this->page)->assertForbidden();
    $this->actingAs($roomsOnly, 'staff')->put($this->page, ['overview_title' => ['id' => 'Diambil']])->assertForbidden();
    $this->actingAs($roomsOnly, 'staff')->get('http://localhost/admin')->assertDontSee('Konten beranda');
    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin')->assertSee('href="'.$this->page.'"', false);
    expect(HotelContent::query()->count())->toBe(0);
});
