<?php

declare(strict_types=1);

use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\Slider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Support\LegacyFixture;

/**
 * Membuat folder "public" tiruan milik sistem lama, berisi beberapa gambar kecil.
 */
function legacyPublicFolder(): string
{
    $root = storage_path('framework/testing/legacy-public-'.uniqid());
    // PNG 1×1 piksel.
    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true);

    $files = [
        'assets/images/menu/hotel/logo.png',
        'assets/thumbnail/slider/slide.png',
        'assets/thumbnail/menu/room/kamar-a.png',
        // Hanya ada di folder kedua yang dicoba.
        'assets/images/menu/room/kamar-b.png',
        'assets/thumbnail/menu/gallery/foto.png',
        // Tidak boleh terjangkau lewat nama berkas "../rahasia.png".
        'assets/thumbnail/menu/rahasia.png',
        // Isinya gambar, tetapi namanya bisa dijalankan sebagai skrip.
        'assets/thumbnail/menu/room/kamar.php.png',
    ];

    foreach ($files as $file) {
        File::ensureDirectoryExists(dirname($root.'/'.$file));
        File::put($root.'/'.$file, $png);
    }

    // Berekstensi gambar, tetapi isinya skrip.
    File::put($root.'/assets/thumbnail/menu/room/bukan-gambar.png', '<?php echo "bukan gambar";');

    return $root;
}

beforeEach(function (): void {
    Storage::fake('public');
    // Laporan impor ditulis di disk local; dipalsukan supaya tidak menumpuk di storage sungguhan.
    Storage::fake('local');
    LegacyFixture::create();
    $this->artisan('legacy:import', ['--cutover' => '2026-09-14'])->assertSuccessful();
    $this->source = legacyPublicFolder();
});

afterEach(function (): void {
    File::deleteDirectory($this->source);
    LegacyFixture::drop();
});

it('menyalin gambar ke baris pemiliknya dan mencatat nama berkas lamanya', function (): void {
    $this->artisan('legacy:import-media', ['source' => $this->source])
        ->expectsOutputToContain('Ditolak')
        ->expectsOutputToContain(Storage::disk('local')->path('legacy-import/gambar-'))
        ->assertSuccessful();

    $room = Room::query()->findOrFail(1);

    expect(Hotel::query()->findOrFail(1)->getMedia('logo'))->toHaveCount(1)
        ->and(Slider::query()->findOrFail(1)->getFirstMedia('image')?->getCustomProperty('legacy_file'))->toBe('slide.png')
        ->and(GalleryItem::query()->findOrFail(1)->getMedia('image'))->toHaveCount(1)
        // Dua berkas ditemukan (di dua folder berbeda); satu hilang, satu keluar folder, satu tanpa kamar,
        // dan dua ditolak: kamar.php.png karena namanya, bukan-gambar.png karena isinya.
        ->and($room->getMedia('images')->map(fn (Media $media): mixed => $media->getCustomProperty('legacy_file'))->all())
        ->toBe(['kamar-a.png', 'kamar-b.png'])
        ->and(Media::query()->count())->toBe(5);

    Storage::disk('public')->assertExists($room->getFirstMedia('images')->getPathRelativeToRoot());

    // Berkas asli tidak dipindahkan.
    expect(File::exists($this->source.'/assets/thumbnail/menu/room/kamar-a.png'))->toBeTrue();

    // Laporan gambar tersimpan di disk local, di samping laporan impor data.
    $reports = Storage::disk('local')->files('legacy-import');
    $media = array_values(array_filter($reports, fn (string $file): bool => str_starts_with($file, 'legacy-import/gambar-')));
    expect($media)->toHaveCount(1)
        ->and(json_decode((string) Storage::disk('local')->get($media[0]), true)['rejected'])->toHaveCount(2);
});

it('mencari logo di folder ikon bila logo tidak ada di folder hotel', function (): void {
    // Sistem lama bisa menghapus logo dari folder hotel, sedangkan berkas yang sama tersisa di folder ikon.
    DB::connection('legacy')->table('hotel')->where('id', 5)->update(['logo' => 'logo-lima.png', 'icon' => 'logo-lima.png']);
    $logo = File::get($this->source.'/assets/images/menu/hotel/logo.png');
    File::ensureDirectoryExists($this->source.'/assets/thumbnail/menu/icon');
    File::put($this->source.'/assets/thumbnail/menu/icon/logo-lima.png', $logo);
    // Nama logo hotel satu juga ada di folder ikon, dengan isi lain (PNG 2×1 piksel); folder hotel tetap didahulukan.
    File::put($this->source.'/assets/thumbnail/menu/icon/logo.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAIAAAB7QOjdAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAD0lEQVQImWNgYGD4z8AAAAMEAQDuugDQAAAAAElFTkSuQmCC', true));

    $this->artisan('legacy:import-media', ['source' => $this->source])->assertSuccessful();

    $lima = Hotel::query()->findOrFail(5);
    $satu = Hotel::query()->findOrFail(1)->getFirstMedia('logo');

    expect($lima->getFirstMedia('logo')?->getCustomProperty('legacy_file'))->toBe('logo-lima.png')
        ->and($lima->getFirstMedia('icon')?->getCustomProperty('legacy_file'))->toBe('logo-lima.png')
        ->and(Storage::disk('public')->get((string) $satu?->getPathRelativeToRoot()))->toBe($logo);
});

it('tidak menyalin ulang gambar yang sudah dipindahkan', function (): void {
    $this->artisan('legacy:import-media', ['source' => $this->source])->assertSuccessful();
    $this->artisan('legacy:import-media', ['source' => $this->source])->assertSuccessful();

    expect(Media::query()->count())->toBe(5);
});

it('menolak folder yang bukan folder public sistem lama', function (): void {
    $this->artisan('legacy:import-media', ['source' => storage_path('framework')])
        ->expectsOutputToContain('tidak berisi folder assets')
        ->assertFailed();
});
