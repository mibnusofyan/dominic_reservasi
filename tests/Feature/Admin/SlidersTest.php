<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\Slider;
use App\Domain\Staff\Staff;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
    $this->sliders = 'http://localhost/admin/sliders';
    $this->list = 'http://localhost/admin/home-content#slider';
});

function sliderFor(Hotel $hotel, string $title, int $order, bool $image = false): Slider
{
    $slider = Slider::query()->create(['hotel_id' => $hotel->id, 'title' => ['id' => $title], 'sort_order' => $order]);
    if ($image) {
        $slider->addMedia(UploadedFile::fake()->image(Str::slug($title).'.jpg', 160, 70))->toMediaCollection('image');
    }

    return $slider;
}

/**
 * Judul slider sebuah hotel menurut urutan tampil.
 *
 * @return list<string>
 */
function sliderTitles(Hotel $hotel): array
{
    return Slider::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->get()
        ->map(fn (Slider $slider): string => $slider->title['id'] ?? '')->all();
}

it('menambah slider dengan gambar di akhir urutan, lalu tampil di beranda', function (): void {
    sliderFor($this->hotel, 'Slider lama', 3);
    // Urutan hotel lain tidak dihitung.
    sliderFor($this->other, 'Slider hotel lain', 9);

    $this->actingAs($this->staff, 'staff')->get($this->sliders.'/create')->assertOk()->assertSee('Slider baru');
    $this->actingAs($this->staff, 'staff')->post($this->sliders, [
        'image' => UploadedFile::fake()->image('depan.jpg', 1600, 700),
        'title' => ['id' => 'Selamat datang', 'en' => 'Welcome'],
        'description' => ['id' => 'Di pusat kota', 'en' => ''],
    ])->assertRedirect($this->list)->assertSessionHas('status', 'Slider ditambahkan.');

    $slider = Slider::query()->latest('id')->firstOrFail();
    expect($slider->only(['hotel_id', 'title', 'description', 'sort_order']))->toBe([
        'hotel_id' => $this->hotel->id,
        'title' => ['id' => 'Selamat datang', 'en' => 'Welcome'],
        'description' => ['id' => 'Di pusat kota'],
        'sort_order' => 4,
    ]);
    $media = $slider->getFirstMedia('image');
    expect($media)->not->toBeNull();
    Storage::disk('public')->assertExists($media->getPathRelativeToRoot());

    $this->get('http://satu.dominicgroups.test/')
        ->assertSeeInOrder(['Slider lama', 'Selamat datang', 'Di pusat kota'])
        ->assertSee('depan-large.webp');
    $this->withSession(['locale' => 'en'])->get('http://satu.dominicgroups.test/')->assertSee('Welcome')->assertSee('Di pusat kota');
});

it('menolak slider tanpa gambar, dengan berkas yang salah, atau teks yang terlalu panjang', function (): void {
    $post = fn (array $form) => $this->actingAs($this->staff, 'staff')->post($this->sliders, $form);

    $post(['title' => ['id' => 'Tanpa gambar']])->assertSessionHasErrors(['image' => 'Pilih gambar slider.']);
    $post(['image' => UploadedFile::fake()->create('slider.pdf', 50, 'application/pdf')])->assertSessionHasErrors(['image' => 'Berkas itu bukan gambar.']);
    $post(['image' => UploadedFile::fake()->image('slider.jpg', 160, 70), 'title' => ['en' => str_repeat('a', 101)]])
        ->assertSessionHasErrors(['title.en' => 'Judul (Inggris) paling banyak 100 karakter.']);

    expect(Slider::query()->count())->toBe(0);
});

it('mengubah teks slider dan mengganti gambarnya', function (): void {
    $slider = sliderFor($this->hotel, 'Lama', 1, image: true);
    $old = $slider->getFirstMedia('image');
    $edit = $this->sliders.'/'.$slider->id;

    $this->actingAs($this->staff, 'staff')->get($edit.'/edit')->assertOk()->assertSee('value="Lama"', false)->assertSee('alt="Gambar slider saat ini"', false);

    // Tanpa gambar baru, gambar lama tetap.
    $this->actingAs($this->staff, 'staff')->put($edit, ['title' => ['id' => 'Baru', 'en' => 'New'], 'description' => ['id' => 'Deskripsi baru']])
        ->assertRedirect($edit.'/edit')->assertSessionHas('status', 'Slider disimpan.');
    $slider->refresh();
    expect([$slider->title, $slider->description])->toBe([['id' => 'Baru', 'en' => 'New'], ['id' => 'Deskripsi baru']])
        ->and($slider->getMedia('image')->modelKeys())->toBe([$old?->id]);

    $this->actingAs($this->staff, 'staff')->put($edit, ['title' => ['id' => 'Baru'], 'image' => UploadedFile::fake()->image('ganti.jpg', 1600, 700)]);
    $slider->refresh();
    expect($slider->getMedia('image'))->toHaveCount(1)
        ->and($slider->getFirstMedia('image')?->name)->toBe('ganti')
        ->and($slider->title)->toBe(['id' => 'Baru']);
    Storage::disk('public')->assertMissing($old?->getPathRelativeToRoot() ?? '');
});

it('memindahkan urutan slider naik dan turun', function (): void {
    $a = sliderFor($this->hotel, 'A', 1);
    $b = sliderFor($this->hotel, 'B', 2);
    sliderFor($this->other, 'Z', 1);
    $move = fn (Slider $slider, string $direction) => $this->actingAs($this->staff, 'staff')
        ->post($this->sliders.'/'.$slider->id.'/move', ['direction' => $direction]);

    $move($b, 'up')->assertRedirect($this->list);
    expect(sliderTitles($this->hotel))->toBe(['B', 'A']);
    // Di ujung urutan tidak ada yang berubah, dan kembali tanpa galat.
    $move($b, 'up')->assertRedirect($this->list);
    $move($a, 'down')->assertRedirect($this->list);
    expect(sliderTitles($this->hotel))->toBe(['B', 'A'])
        ->and(sliderTitles($this->other))->toBe(['Z']);
});

it('menghapus slider beserta gambarnya', function (): void {
    $slider = sliderFor($this->hotel, 'Lama', 1, image: true);
    $path = $slider->getFirstMedia('image')?->getPathRelativeToRoot() ?? '';
    Storage::disk('public')->assertExists($path);

    $this->actingAs($this->staff, 'staff')->get($this->sliders.'/'.$slider->id.'/edit')->assertSee('Ya, hapus slider');
    $this->actingAs($this->staff, 'staff')->delete($this->sliders.'/'.$slider->id)
        ->assertRedirect($this->list)->assertSessionHas('status', 'Slider dihapus.');

    expect(Slider::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
});

it('membatasi jumlah slider per hotel', function (): void {
    foreach (range(1, 10) as $number) {
        sliderFor($this->hotel, 'Slider '.$number, $number);
    }
    $full = 'Sudah ada 10 slider, batas paling banyak. Hapus slider lama dulu sebelum menambah.';

    $this->actingAs($this->staff, 'staff')->get($this->sliders.'/create')->assertRedirect($this->list)->assertSessionHas('error', $full);
    $this->actingAs($this->staff, 'staff')->post($this->sliders, ['image' => UploadedFile::fake()->image('x.jpg', 16, 7)])
        ->assertSessionHas('error', $full);
    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin/home-content')
        ->assertSee('Sudah ada 10 slider, batas paling banyak.')
        ->assertDontSee('Tambah slider');
    expect(Slider::query()->count())->toBe(10);
});

it('hanya untuk slider hotel aktif, oleh staf yang punya hak hotel', function (): void {
    $foreign = sliderFor($this->other, 'Slider hotel lain', 1);
    $url = $this->sliders.'/'.$foreign->id;

    $this->actingAs($this->staff, 'staff')->get($url.'/edit')->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put($url, ['title' => ['id' => 'Diambil']])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($url.'/move', ['direction' => 'up'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete($url)->assertNotFound();
    expect($foreign->fresh()?->title)->toBe(['id' => 'Slider hotel lain']);

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get($this->sliders.'/create')->assertForbidden();
    $this->actingAs($plain, 'staff')->post($this->sliders, ['image' => UploadedFile::fake()->image('x.jpg', 16, 7)])->assertForbidden();
});
