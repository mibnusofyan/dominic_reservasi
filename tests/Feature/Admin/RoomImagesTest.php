<?php

declare(strict_types=1);

use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use App\Support\Gallery;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    Storage::fake('public');
    $this->hotel = Hotel::factory()->create(['code' => 'DM']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);

    Permission::findOrCreate('rooms.manage', 'staff');
    Role::findOrCreate('staf-kamar', 'staff')->syncPermissions(['rooms.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-kamar');
    $this->staff->hotels()->attach($this->hotel);
    $this->edit = 'http://localhost/admin/rooms/'.$this->room->id.'/edit';
    $this->images = 'http://localhost/admin/rooms/'.$this->room->id.'/images';
});

function roomImage(Room $room, string $name): Media
{
    return $room->addMedia(UploadedFile::fake()->image($name.'.jpg', 40, 30))->toMediaCollection('images');
}

/**
 * Nama gambar kamar menurut urutan tampil.
 *
 * @return list<string>
 */
function imageNames(Room $room): array
{
    return Gallery::images($room, 'images')->pluck('name')->all();
}

it('mengunggah beberapa gambar ke akhir urutan, dengan gambar pertama sebagai sampul', function (): void {
    roomImage($this->room, 'lama');

    $this->actingAs($this->staff, 'staff')
        ->post($this->images, ['images' => [UploadedFile::fake()->image('depan.jpg', 1200, 800), UploadedFile::fake()->image('kamar.png', 800, 600)]])
        ->assertRedirect($this->edit.'#gambar')
        ->assertSessionHas('status', '2 gambar ditambahkan. Ukuran kecil dan besarnya disiapkan di latar belakang.');

    expect(imageNames($this->room))->toBe(['lama', 'depan', 'kamar']);
    $added = Gallery::images($this->room, 'images')->last();
    Storage::disk('public')->assertExists($added->getPathRelativeToRoot());
    expect($added->hasGeneratedConversion('thumb'))->toBeTrue()
        ->and($this->room->fresh()?->imageUrl('images', 'thumb'))->toContain('lama-thumb');

    $this->actingAs($this->staff, 'staff')->get($this->edit)
        ->assertSeeInOrder(['Gambar kamar', 'alt="Gambar 1 Deluxe Twin"', 'Sampul', 'alt="Gambar 2 Deluxe Twin"', 'alt="Gambar 3 Deluxe Twin"'], false)
        ->assertSee('<span class="sr-only">Naikkan gambar 2 Deluxe Twin</span>', false)
        ->assertSee('Masih bisa ditambah 7 gambar (paling banyak 10).');
    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin/rooms')->assertSee('<td class="px-3 py-3 text-right">3</td>', false);
});

it('mengubah urutan gambar, sehingga sampul ikut berganti', function (): void {
    $a = roomImage($this->room, 'a');
    $b = roomImage($this->room, 'b');
    roomImage($this->room, 'c');
    $move = fn (Media $media, string $direction) => $this->actingAs($this->staff, 'staff')
        ->post($this->images.'/'.$media->id.'/move', ['direction' => $direction]);

    $move($b, 'up')->assertRedirect($this->edit.'#gambar');
    expect(imageNames($this->room))->toBe(['b', 'a', 'c'])
        ->and($this->room->fresh()?->imageUrl('images', 'thumb'))->toContain('b-thumb');

    $move($a, 'down');
    // Gambar paling bawah tidak bisa turun lagi, dan yang paling atas tidak bisa naik lagi; keduanya kembali tanpa galat.
    $move($a, 'down')->assertRedirect($this->edit.'#gambar');
    $move($b, 'up')->assertRedirect($this->edit.'#gambar');
    expect(imageNames($this->room))->toBe(['b', 'c', 'a']);

    $move($a, 'samping')->assertSessionHasErrors('direction');
    expect(imageNames($this->room))->toBe(['b', 'c', 'a'])
        ->and(Gallery::images($this->room, 'images')->pluck('order_column')->all())->toBe([1, 2, 3]);
});

it('menghapus gambar beserta berkas asli dan ukuran turunannya', function (): void {
    $a = roomImage($this->room, 'a');
    roomImage($this->room, 'b');
    $files = [$a->getPathRelativeToRoot(), $a->getPathRelativeToRoot('thumb'), $a->getPathRelativeToRoot('large')];
    foreach ($files as $file) {
        Storage::disk('public')->assertExists($file);
    }

    $this->actingAs($this->staff, 'staff')->delete($this->images.'/'.$a->id)
        ->assertRedirect($this->edit.'#gambar')
        ->assertSessionHas('status', 'Gambar dihapus.');

    expect(imageNames($this->room))->toBe(['b']);
    foreach ($files as $file) {
        Storage::disk('public')->assertMissing($file);
    }
});

it('menolak berkas yang bukan gambar, terlalu besar, atau terlalu banyak', function (): void {
    $upload = fn (array $files) => $this->actingAs($this->staff, 'staff')->post($this->images, ['images' => $files]);

    $upload([])->assertSessionHasErrorsIn('images', ['images' => 'Pilih paling sedikit satu gambar.']);
    $upload([UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf')])->assertSessionHasErrorsIn('images', ['images.0' => 'Berkas itu bukan gambar.']);
    $upload([UploadedFile::fake()->image('animasi.gif', 10, 10)])->assertSessionHasErrorsIn('images', ['images.0' => 'Gambar harus berformat JPEG, PNG, atau WebP.']);
    $upload([UploadedFile::fake()->image('besar.jpg', 100, 100)->size(6000)])->assertSessionHasErrorsIn('images', ['images.0' => 'Setiap gambar paling besar 5 MB.']);
    $upload([UploadedFile::fake()->image('lebar.jpg', 5001, 10)])->assertSessionHasErrorsIn('images', ['images.0' => 'Setiap gambar paling besar 5000 × 5000 piksel.']);
    expect(imageNames($this->room))->toBe([]);

    foreach (range(1, 9) as $number) {
        roomImage($this->room, 'g'.$number);
    }
    $upload([UploadedFile::fake()->image('x.jpg', 10, 10), UploadedFile::fake()->image('y.jpg', 10, 10)])
        ->assertSessionHasErrorsIn('images', ['images' => 'Paling banyak 10 gambar; sekarang sudah ada 9, jadi tambahkan paling banyak 1 gambar lagi.']);
    expect(imageNames($this->room))->toHaveCount(9);

    roomImage($this->room, 'g10');
    $upload([UploadedFile::fake()->image('x.jpg', 10, 10)])
        ->assertSessionHas('error', 'Kamar ini sudah punya 10 gambar. Hapus gambar lama dulu sebelum menambah.');
    $this->actingAs($this->staff, 'staff')->get($this->edit)
        ->assertSee('Sudah ada 10 gambar, batas paling banyak.')
        ->assertDontSee('name="images[]"', false);

    // Galat unggahan tampil di kartu gambar.
    Gallery::delete(Gallery::images($this->room, 'images')->last());
    $upload([UploadedFile::fake()->image('animasi.gif', 10, 10)]);
    $this->actingAs($this->staff, 'staff')->get($this->edit)->assertSee('Gambar harus berformat JPEG, PNG, atau WebP.');
});

it('hanya untuk gambar kamar hotel aktif, oleh staf yang punya hak kamar', function (): void {
    $foreignRoom = roomFor($this->other, ['name' => 'Kamar Hotel Lain']);
    $foreignImage = roomImage($foreignRoom, 'asing');
    $sibling = roomFor($this->hotel, ['name' => 'Suite']);
    $siblingImage = roomImage($sibling, 'suite');
    $foreign = 'http://localhost/admin/rooms/'.$foreignRoom->id.'/images';

    $this->actingAs($this->staff, 'staff')->post($foreign, ['images' => [UploadedFile::fake()->image('x.jpg', 10, 10)]])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($foreign.'/'.$foreignImage->id.'/move', ['direction' => 'up'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete($foreign.'/'.$foreignImage->id)->assertNotFound();
    // Gambar kamar lain tidak bisa diubah lewat alamat kamar ini.
    $this->actingAs($this->staff, 'staff')->delete($this->images.'/'.$siblingImage->id)->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($this->images.'/'.$siblingImage->id.'/move', ['direction' => 'up'])->assertNotFound();

    expect(imageNames($foreignRoom))->toBe(['asing'])->and(imageNames($sibling))->toBe(['suite']);

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->post($this->images, ['images' => [UploadedFile::fake()->image('x.jpg', 10, 10)]])->assertForbidden();
    expect(imageNames($this->room))->toBe([]);
});

it('membersihkan folder gambar yatim setiap malam, tanpa menyentuh gambar yang dipakai', function (): void {
    $kept = roomImage($this->room, 'dipakai');
    // Berkas turunan yang ditulis pekerja antrean setelah gambarnya dihapus.
    Storage::disk('public')->put('99999/conversions/yatim-large.webp', 'x');

    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'media-library:clean'));
    expect($event?->expression)->toBe('30 3 * * *')
        ->and((string) $event?->command)->toContain('--force');

    $this->artisan('media-library:clean --force')->assertSuccessful();

    Storage::disk('public')->assertMissing('99999/conversions/yatim-large.webp');
    Storage::disk('public')->assertExists($kept->getPathRelativeToRoot());
    Storage::disk('public')->assertExists($kept->getPathRelativeToRoot('thumb'));
});
