<?php

declare(strict_types=1);

use App\Domain\Catalog\Event;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Hotel\Slider;
use Illuminate\Support\Facades\DB;

/**
 * Menjalankan migrasi pembersihan HTML impor pada data yang sudah ada, seperti saat deploy ke staging dan produksi.
 */
function convertLegacyHtml(): void
{
    (require database_path('migrations/2026_12_08_000001_convert_legacy_html_to_plain_text.php'))->up();
}

it('menjadikan teks impor yang bertag teks biasa, tanpa menyentuh teks tanpa tag', function (): void {
    $hotel = Hotel::factory()->create(['description' => '<p>Hotel di pusat kota.</p>']);
    $tagged = roomFor($hotel, ['name' => 'Kamar Bertag', 'description' => "<p>Standard 2 Bed (Room Only)<br />\r\nLuas Kamar 20m</p>"]);
    $plain = roomFor($hotel, ['name' => 'Kamar Polos', 'description' => "Kamar luas\r\nBalkon & taman, gratis untuk anak <12 tahun"]);
    $empty = roomFor($hotel, ['name' => 'Kamar Kosong', 'description' => null]);
    $onlyTags = roomFor($hotel, ['name' => 'Kamar Tag Saja', 'description' => '<p>&nbsp;</p>']);
    $trashed = roomFor($hotel, ['name' => 'Kamar Dihapus', 'description' => '<p>Kamar lama</p>']);
    $trashed->delete();
    $facility = Facility::query()->create(['hotel_id' => $hotel->id, 'name' => 'Kolam', 'description' => '<p>Buka<br>setiap hari</p>']);
    $event = Event::query()->create(['hotel_id' => $hotel->id, 'title' => 'Malam <b>tahun</b> baru', 'content' => "<p>Acara</p>\r\n<p>Mulai pukul 19.00</p>"]);
    $content = HotelContent::query()->create([
        'hotel_id' => $hotel->id,
        'overview_title' => ['id' => 'Selamat datang'],
        'overview_description' => ['id' => "<p>Selamat datang<br />\r\ndi hotel kami</p>", 'en' => 'Welcome'],
    ]);
    $slider = Slider::query()->create(['hotel_id' => $hotel->id, 'title' => ['id' => 'Judul'], 'description' => ['id' => '<p>&nbsp;</p>', 'en' => '<p>Cozy rooms</p>']]);
    $untouched = Slider::query()->create(['hotel_id' => $hotel->id, 'description' => ['id' => 'Tanpa tag', 'en' => 'Kids <12 free']]);
    $untouchedJson = DB::table('sliders')->where('id', $untouched->id)->value('description');
    $updatedAt = $tagged->fresh()?->updated_at;
    $this->travel(1)->hours();

    convertLegacyHtml();

    expect($tagged->fresh()?->description)->toBe("Standard 2 Bed (Room Only)\nLuas Kamar 20m")
        ->and($plain->fresh()?->description)->toBe("Kamar luas\r\nBalkon & taman, gratis untuk anak <12 tahun")
        ->and($empty->fresh()?->description)->toBeNull()
        ->and($onlyTags->fresh()?->description)->toBeNull()
        ->and(Room::withTrashed()->findOrFail($trashed->id)->description)->toBe('Kamar lama')
        ->and($facility->fresh()?->description)->toBe("Buka\nsetiap hari")
        ->and($event->fresh()?->content)->toBe("Acara\n\nMulai pukul 19.00")
        // Judul tidak termasuk teks yang dibersihkan.
        ->and($event->fresh()?->title)->toBe('Malam <b>tahun</b> baru')
        ->and($hotel->fresh()?->description)->toBe('Hotel di pusat kota.')
        ->and($content->fresh()?->overview_description)->toBe(['id' => "Selamat datang\ndi hotel kami", 'en' => 'Welcome'])
        ->and($content->fresh()?->overview_title)->toBe(['id' => 'Selamat datang'])
        // Terjemahan yang kosong setelah dibersihkan tidak disimpan.
        ->and($slider->fresh()?->description)->toBe(['en' => 'Cozy rooms'])
        // Teks dua bahasa tanpa tag tidak ditulis ulang sama sekali.
        ->and(DB::table('sliders')->where('id', $untouched->id)->value('description'))->toBe($untouchedJson)
        // Waktu ubah tidak disentuh.
        ->and($tagged->fresh()?->updated_at?->equalTo($updatedAt))->toBeTrue();
});

it('aman dijalankan ulang', function (): void {
    $hotel = Hotel::factory()->create();
    $room = roomFor($hotel, ['description' => '<p>Ketik &lt;b&gt; untuk huruf tebal<br>Baris kedua</p>']);
    $slider = Slider::query()->create(['hotel_id' => $hotel->id, 'description' => ['id' => '<p>Satu<br>Dua</p>']]);

    convertLegacyHtml();
    $room1 = DB::table('rooms')->where('id', $room->id)->value('description');
    $slider1 = DB::table('sliders')->where('id', $slider->id)->value('description');
    convertLegacyHtml();

    expect($room1)->toBe("Ketik &lt;b&gt; untuk huruf tebal\nBaris kedua")
        ->and(DB::table('rooms')->where('id', $room->id)->value('description'))->toBe($room1)
        ->and(DB::table('sliders')->where('id', $slider->id)->value('description'))->toBe($slider1)
        ->and($slider->fresh()?->description)->toBe(['id' => "Satu\nDua"]);
});
