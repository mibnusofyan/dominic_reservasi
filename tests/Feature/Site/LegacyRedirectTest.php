<?php

declare(strict_types=1);

use App\Domain\Catalog\Event;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Hotel\Hotel;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->base = 'http://satu.dominicgroups.test';
});

it('mengalihkan halaman yang hanya berganti alamat', function (string $from, string $to): void {
    $this->get($this->base.$from)->assertStatus(301)->assertRedirect($this->base.$to);
})->with([
    'promo' => ['/promo', '/promos'],
    'galeri tanpa kategori' => ['/galery', '/facilities'],
    'promo mobile' => ['/promo-mobile', '/promos'],
    'acara mobile' => ['/events-mobile', '/events'],
    'fasilitas mobile' => ['/facilities-mobile', '/facilities'],
    'kamar mobile' => ['/building-mobile', '/rooms'],
    'area gedung' => ['/building-area', '/rooms'],
    'area cottage' => ['/cottages-area', '/rooms'],
    'cari kamar' => ['/reservasi-online', '/rooms'],
    'cari kamar mobile' => ['/reservasi-online-mobile', '/rooms'],
    'cari kamar terurut' => ['/reservasi-online/termurah', '/rooms'],
    'detail fasilitas' => ['/facilities/Kolam%20Renang', '/facilities'],
]);

it('mengalihkan detail kamar lama dari ID polos maupun nama kamar', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Deluxe Double']);
    $target = $this->base.'/rooms/'.$room->urlKey();

    // Bentuk dari daftar kamar lama: ID polos lalu ID terenkripsi.
    $this->get($this->base.'/room/detail-room-mobile/'.$room->id.'/eyJpdiI6IkFCQyJ9')->assertStatus(301)->assertRedirect($target);
    // Bentuk dari halaman lain: nama kamar lalu ID polos.
    $this->get($this->base.'/room/detail-room/Deluxe%20Double/'.$room->id)->assertRedirect($target);
    // Hanya nama kamar yang bisa dikenali.
    $this->get($this->base.'/room/detail-room/deluxe%20double/eyJpdiI6IkFCQyJ9')->assertRedirect($target);
    // Halaman reservasi lama yang menunjuk satu kamar.
    $this->get($this->base.'/reservasi-room-detail/'.$room->id)->assertRedirect($target);
    $this->get($this->base.'/detail-reservasi/'.$room->id)->assertRedirect($target);
});

it('mengalihkan kamar yang sudah tidak ada atau milik hotel lain ke daftar kamar', function (): void {
    $foreign = roomFor(Hotel::factory()->create(), ['name' => 'Kamar Hotel Lain']);
    $inactive = roomFor($this->hotel, ['name' => 'Kamar Nonaktif', 'is_active' => false]);

    foreach ([$foreign->id, $inactive->id, 99999] as $id) {
        $this->get($this->base.'/room/detail-room-mobile/'.$id.'/x')->assertStatus(301)->assertRedirect($this->base.'/rooms');
    }
});

it('mengalihkan acara dan kategori galeri lama', function (): void {
    $event = Event::query()->create(['hotel_id' => $this->hotel->id, 'title' => 'Malam Tahun Baru']);
    $rooms = GalleryCategory::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Rooms']);
    $deluxe = GalleryCategory::query()->create(['hotel_id' => $this->hotel->id, 'parent_id' => $rooms->id, 'name' => 'Deluxe']);

    $this->get($this->base.'/event-details/'.$event->id)->assertStatus(301)->assertRedirect($this->base.'/events/'.$event->urlKey());
    $this->get($this->base.'/event-details-mobile/'.$event->id)->assertRedirect($this->base.'/events/'.$event->urlKey());
    $this->get($this->base.'/event-details/99999')->assertRedirect($this->base.'/events');

    // Menu lama menautkan kategori dengan garis miring di akhir.
    $this->get($this->base.'/galery/'.$rooms->id.'/')->assertStatus(301)->assertRedirect($this->base.'/gallery/'.$rooms->urlKey());
    $this->get($this->base.'/galery/'.$deluxe->id)->assertRedirect($this->base.'/gallery/'.$rooms->urlKey().'#sub-'.$deluxe->id);
    $this->get($this->base.'/galery/99999')->assertRedirect($this->base.'/facilities');
});

it('menyimpan pilihan bahasa dari parameter lang lama lalu mengalihkan ke alamat tanpa parameter itu', function (): void {
    $room = roomFor($this->hotel);

    $this->get($this->base.'/?lang=en')->assertStatus(301)->assertRedirect($this->base);
    $this->get($this->base.'/')->assertSee('lang="en"', false);

    $tomorrow = today()->addDay()->toDateString();

    $this->get($this->base.'/rooms/'.$room->urlKey().'?lang=id&check_in='.$tomorrow)
        ->assertRedirect($this->base.'/rooms/'.$room->urlKey().'?check_in='.$tomorrow);
    $this->get($this->base.'/')->assertSee('lang="id"', false);

    // Kode bahasa yang tidak didukung diabaikan.
    $this->get($this->base.'/?lang=zh')->assertOk();
});

it('mengalihkan gambar lama ke gambar di pustaka media', function (): void {
    Storage::fake('public');
    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true);

    $media = $this->hotel->addMediaFromString($png)->usingFileName('logo.png')
        ->withCustomProperties(['legacy_file' => '1718162467logo-dm-150px.png'])
        ->toMediaCollection('logo');

    $response = $this->get('http://dominicgroups.test/assets/thumbnail/menu/hotel/1718162467logo-dm-150px.png')->assertStatus(301);

    expect($response->headers->get('Location'))->toEndWith('/storage/'.$media->id.'/conversions/logo-large.webp');

    $this->get('http://dominicgroups.test/assets/thumbnail/menu/hotel/tidak-ada.png')->assertNotFound();
    $this->get('http://dominicgroups.test/assets/images/menu/hotel/berkas.php')->assertNotFound();
});

it('tidak mengalihkan alamat situs lama di situs grup bila halamannya milik situs hotel', function (): void {
    $this->get('http://dominicgroups.test/promo')->assertNotFound();
    $this->get('http://dominicgroups.test/room/detail-room-mobile/1/x')->assertNotFound();
});
