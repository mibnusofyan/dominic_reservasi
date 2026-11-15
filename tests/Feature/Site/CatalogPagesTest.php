<?php

declare(strict_types=1);

use App\Domain\Catalog\Event;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Hotel\Hotel;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
});

/**
 * Kategori galeri utama dengan subkategori, dan beberapa foto.
 *
 * @return array{GalleryCategory, GalleryCategory, GalleryCategory}
 */
function galleryFor(Hotel $hotel): array
{
    $rooms = GalleryCategory::query()->create(['hotel_id' => $hotel->id, 'name' => 'Rooms', 'sort_order' => 1]);
    $deluxe = GalleryCategory::query()->create(['hotel_id' => $hotel->id, 'parent_id' => $rooms->id, 'name' => 'Deluxe', 'sort_order' => 1]);
    $empty = GalleryCategory::query()->create(['hotel_id' => $hotel->id, 'name' => 'Swimming Pools', 'sort_order' => 2]);

    GalleryItem::query()->create(['hotel_id' => $hotel->id, 'gallery_category_id' => $rooms->id, 'title' => 'Koridor kamar']);
    GalleryItem::query()->create(['hotel_id' => $hotel->id, 'gallery_category_id' => $deluxe->id, 'title' => 'Deluxe dari jendela']);
    GalleryItem::query()->create(['hotel_id' => $hotel->id, 'gallery_category_id' => $deluxe->id, 'title' => 'Kamar mandi deluxe']);

    return [$rooms, $deluxe, $empty];
}

it('menampilkan fasilitas dan kartu galeri yang punya foto saja', function (): void {
    Facility::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Kolam renang', 'description' => '<p>Buka 06.00–21.00</p>']);
    [$rooms] = galleryFor($this->hotel);

    $this->get('http://satu.dominicgroups.test/facilities')
        ->assertOk()
        ->assertSee('Kolam renang')
        ->assertSee('Buka 06.00–21.00')
        ->assertSee('Galeri fasilitas')
        // Foto subkategori ikut dihitung ke kategori utamanya.
        ->assertSee('Rooms')->assertSee('3 foto')
        ->assertSee('href="http://satu.dominicgroups.test/gallery/'.$rooms->urlKey().'"', false)
        // Kategori tanpa foto tidak ditampilkan.
        ->assertDontSee('Swimming Pools');
});

it('mengelompokkan foto galeri per subkategori', function (): void {
    [$rooms, $deluxe] = galleryFor($this->hotel);

    $this->get('http://satu.dominicgroups.test/gallery/'.$rooms->urlKey())
        ->assertOk()
        ->assertSee('<h1 class="section-title mt-2">Rooms</h1>', false)
        ->assertSeeInOrder(['Koridor kamar', 'id="sub-'.$deluxe->id.'"', 'Deluxe', 'Deluxe dari jendela', 'Kamar mandi deluxe'], false);
});

it('mengalihkan alamat subkategori ke bagiannya di kategori utama', function (): void {
    [$rooms, $deluxe] = galleryFor($this->hotel);

    $this->get('http://satu.dominicgroups.test/gallery/'.$deluxe->urlKey())
        ->assertStatus(301)
        ->assertRedirect('http://satu.dominicgroups.test/gallery/'.$rooms->urlKey().'#sub-'.$deluxe->id);

    $this->get('http://satu.dominicgroups.test/gallery/'.$rooms->id)
        ->assertRedirect('http://satu.dominicgroups.test/gallery/'.$rooms->urlKey());
});

it('tidak menampilkan galeri milik hotel lain', function (): void {
    [$rooms] = galleryFor(Hotel::factory()->create());

    $this->get('http://satu.dominicgroups.test/gallery/'.$rooms->urlKey())->assertNotFound();
});

it('menampilkan paket dan promo, atau pesan bila kosong', function (): void {
    Package::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Paket Akad', 'description' => 'Termasuk dekorasi']);

    $this->get('http://satu.dominicgroups.test/packages')
        ->assertOk()->assertSee('Paket Akad')->assertSee('Termasuk dekorasi');

    $this->get('http://satu.dominicgroups.test/promos')
        ->assertOk()->assertSee('Belum ada promo saat ini.');
});

it('menampilkan daftar dan detail acara', function (): void {
    $event = Event::query()->create([
        'hotel_id' => $this->hotel->id,
        'title' => 'Malam Tahun Baru',
        'content' => '<p>Makan malam bersama.</p><p>Musik langsung.</p>',
        'starts_on' => '2026-12-31',
        'ends_on' => '2027-01-01',
    ]);

    $this->get('http://satu.dominicgroups.test/events')
        ->assertOk()
        ->assertSee('Malam Tahun Baru')
        ->assertSee('31 Desember 2026')
        ->assertSee('1 Januari 2027')
        ->assertSee('Makan malam bersama. Musik langsung.')
        ->assertSee('href="http://satu.dominicgroups.test/events/'.$event->urlKey().'"', false);

    $this->get('http://satu.dominicgroups.test/events/'.$event->urlKey())
        ->assertOk()
        ->assertSee("Makan malam bersama.\n\nMusik langsung.", false);

    $this->get('http://satu.dominicgroups.test/events/'.$event->id)
        ->assertRedirect('http://satu.dominicgroups.test/events/'.$event->urlKey());
});

it('menampilkan paket, promo, dan acara di menu hanya bila ada isinya', function (): void {
    galleryFor($this->hotel);

    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSee('Fasilitas')
        ->assertSee('Semua fasilitas')
        ->assertDontSee('href="http://satu.dominicgroups.test/packages"', false)
        ->assertDontSee('href="http://satu.dominicgroups.test/promos"', false)
        ->assertDontSee('href="http://satu.dominicgroups.test/events"', false);

    Package::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Paket Akad']);
    Promo::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Promo Akhir Tahun']);
    Event::query()->create(['hotel_id' => $this->hotel->id, 'title' => 'Malam Tahun Baru']);

    $this->get('http://satu.dominicgroups.test/')
        ->assertSee('href="http://satu.dominicgroups.test/packages"', false)
        ->assertSee('href="http://satu.dominicgroups.test/promos"', false)
        ->assertSee('href="http://satu.dominicgroups.test/events"', false);
});

it('tidak punya halaman katalog di situs grup', function (): void {
    foreach (['facilities', 'packages', 'promos', 'events', 'gallery/1'] as $path) {
        $this->get('http://dominicgroups.test/'.$path)->assertNotFound();
    }
});
