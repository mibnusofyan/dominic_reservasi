<?php

declare(strict_types=1);

use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Package;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Staff\Staff;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create([
        'name' => 'Hotel Satu',
        'address' => 'Jl. Merdeka 1, Purwokerto',
        'phone' => '(0281) 123456',
        'social_links' => ['instagram' => ['url' => 'https://instagram.example/satu', 'label' => '@satu']],
    ]);
    $this->base = 'http://satu.dominicgroups.test';
});

/**
 * Data JSON-LD bertipe tertentu dari sebuah halaman.
 *
 * @return array<string, mixed>|null
 */
function jsonLdOfType(string $html, string $type): ?array
{
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);

    foreach ($matches[1] as $json) {
        $data = json_decode($json, true);

        if (is_array($data) && ($data['@type'] ?? null) === $type) {
            return $data;
        }
    }

    return null;
}

it('memberi alamat kanonis tanpa parameter tanggal check-in', function (): void {
    $room = roomFor($this->hotel);
    $tomorrow = today()->addDay()->toDateString();

    $this->get($this->base.'/rooms/'.$room->urlKey().'?check_in='.$tomorrow)
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.$this->base.'/rooms/'.$room->urlKey().'">', false)
        ->assertSee('<meta property="og:url" content="'.$this->base.'/rooms/'.$room->urlKey().'">', false);
});

it('memakai deskripsi halaman bila ada, dan deskripsi hotel sebagai bawaan', function (): void {
    HotelContent::query()->create(['hotel_id' => $this->hotel->id, 'overview_description' => ['id' => '<p>Hotel nyaman di pusat kota.</p>']]);

    $this->get($this->base.'/rooms')
        ->assertSee('<meta name="description" content="Daftar kamar Hotel Satu beserta harga per malam.">', false);

    $this->get($this->base.'/facilities')
        ->assertSee('<meta name="description" content="Fasilitas dan galeri foto Hotel Satu.">', false);

    $this->get($this->base.'/promos')
        ->assertSee('<meta name="description" content="Hotel nyaman di pusat kota.">', false)
        ->assertSee('<meta property="og:locale" content="id_ID">', false);
});

it('memberi tanda noindex di luar produksi lewat tag dan header, tanpa melarang perayapan', function (): void {
    config(['site.indexable' => false]);

    $this->get($this->base.'/')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    // Perayapan dibolehkan, supaya mesin pencari bisa membaca tanda noindex di atas.
    $robots = $this->get($this->base.'/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

    expect($robots->getContent())->toBe("User-agent: *\nDisallow:\n");
});

it('membolehkan pengindeksan di produksi, kecuali panel admin', function (): void {
    config(['site.indexable' => true]);

    $this->get($this->base.'/')
        ->assertDontSee('<meta name="robots"', false)
        ->assertHeaderMissing('X-Robots-Tag');

    $this->get($this->base.'/robots.txt')
        ->assertSeeText('Disallow: /admin')
        ->assertSeeText('Sitemap: '.$this->base.'/sitemap.xml');

    $this->get($this->base.'/admin/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->actingAs(Staff::factory()->create(), 'staff')->get($this->base.'/admin')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('memuat data terstruktur hotel di beranda hotel dan data grup di situs grup', function (): void {
    $hotel = jsonLdOfType((string) $this->get($this->base.'/')->getContent(), 'Hotel');

    expect($hotel)->not->toBeNull()
        ->and($hotel['name'])->toBe('Hotel Satu')
        ->and($hotel['url'])->toBe($this->base)
        ->and($hotel['telephone'])->toBe('(0281) 123456')
        ->and($hotel['address'])->toBe(['@type' => 'PostalAddress', 'streetAddress' => 'Jl. Merdeka 1, Purwokerto', 'addressCountry' => 'ID'])
        ->and($hotel['sameAs'])->toBe(['https://instagram.example/satu']);

    $group = jsonLdOfType((string) $this->get('http://dominicgroups.test/')->getContent(), 'Organization');

    expect($group['subOrganization'][0])->toMatchArray(['@type' => 'Hotel', 'name' => 'Hotel Satu', 'url' => $this->base]);
});

it('memuat jejak lokasi sebagai data terstruktur', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Deluxe Double']);
    $breadcrumbs = jsonLdOfType((string) $this->get($this->base.'/rooms/'.$room->urlKey())->getContent(), 'BreadcrumbList');

    expect(array_column($breadcrumbs['itemListElement'], 'name'))->toBe(['Beranda', 'Kamar', 'Deluxe Double'])
        ->and(array_column($breadcrumbs['itemListElement'], 'item'))->toBe([
            $this->base, $this->base.'/rooms', $this->base.'/rooms/'.$room->urlKey(),
        ]);
});

it('tidak membiarkan isi database menutup tag script data terstruktur', function (): void {
    $this->hotel->update(['name' => 'Hotel </script><script>alert(1)</script>']);

    $this->get($this->base.'/')->assertDontSee('</script><script>alert(1)', false);
});

it('membuat sitemap situs hotel dari halaman yang punya isi', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Deluxe Double']);
    roomFor($this->hotel, ['name' => 'Kamar Nonaktif', 'is_active' => false]);
    $category = GalleryCategory::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Lobby']);
    GalleryItem::query()->create(['hotel_id' => $this->hotel->id, 'gallery_category_id' => $category->id, 'title' => 'Lobi']);
    GalleryCategory::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Kosong']);
    Package::query()->create(['hotel_id' => $this->hotel->id, 'name' => 'Paket Akad']);

    $response = $this->get($this->base.'/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    $xml = simplexml_load_string((string) $response->getContent());
    $locs = [];
    foreach ($xml->url as $url) {
        $locs[] = (string) $url->loc;
    }

    expect($locs)->toBe([
        $this->base,
        $this->base.'/rooms',
        $this->base.'/rooms/'.$room->urlKey(),
        $this->base.'/facilities',
        $this->base.'/gallery/'.$category->urlKey(),
        $this->base.'/packages',
        $this->base.'/privacy-policy',
    ]);
});

it('membuat sitemap situs grup hanya dari halaman situs grup', function (): void {
    $xml = simplexml_load_string((string) $this->get('http://dominicgroups.test/sitemap.xml')->getContent());
    $locs = [];
    foreach ($xml->url as $url) {
        $locs[] = (string) $url->loc;
    }

    expect($locs)->toBe(['http://dominicgroups.test', 'http://dominicgroups.test/privacy-policy']);
});

it('membuat favicon persegi PNG 192×192 dari logo hotel dan menyajikannya di head serta /favicon.ico', function (): void {
    Storage::fake('public');

    $media = $this->hotel->addMedia(UploadedFile::fake()->image('logo-cor.png', 171, 100))
        ->toMediaCollection(Hotel::LOGO);

    expect($media->hasGeneratedConversion(Hotel::FAVICON))->toBeTrue();

    $faviconPath = $media->getPath(Hotel::FAVICON);
    $dimensions = getimagesize($faviconPath);

    expect($dimensions)->not->toBeFalse()
        ->and($dimensions[0])->toBe(Hotel::FAVICON_SIZE)
        ->and($dimensions[1])->toBe(Hotel::FAVICON_SIZE)
        ->and($dimensions['mime'])->toBe('image/png');

    $expectedHref = $this->base.$media->getUrl(Hotel::FAVICON);

    $this->get($this->base.'/')
        ->assertOk()
        ->assertSee('<link rel="icon" type="image/png" sizes="192x192" href="'.$expectedHref.'">', false)
        ->assertSee('<link rel="apple-touch-icon" href="'.$expectedHref.'">', false);

    $faviconResponse = $this->get($this->base.'/favicon.ico')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeaderMissing('Content-Security-Policy');

    expect((string) $faviconResponse->headers->get('Cache-Control'))
        ->toContain('public')
        ->toContain('max-age=86400')
        ->and($faviconResponse->getFile()->getPathname())->toBe($faviconPath);
});

it('memakai koleksi icon lama sebagai cadangan favicon bila hotel belum punya logo', function (): void {
    Storage::fake('public');

    $icon = $this->hotel->addMedia(UploadedFile::fake()->image('icon-viena.png', 200, 120))
        ->toMediaCollection(Hotel::ICON);

    $iconHref = $this->base.$icon->getUrl(Hotel::FAVICON);

    $this->get($this->base.'/')
        ->assertOk()
        ->assertSee('<link rel="icon" type="image/png" sizes="192x192" href="'.$iconHref.'">', false);

    expect($this->get($this->base.'/favicon.ico')->assertOk()->getFile()->getPathname())
        ->toBe($icon->getPath(Hotel::FAVICON));

    // Begitu logo ditambahkan, favicon memakai logo baru.
    $logo = $this->hotel->addMedia(UploadedFile::fake()->image('logo-viena.png', 200, 120))
        ->toMediaCollection(Hotel::LOGO);

    $this->get($this->base.'/')
        ->assertOk()
        ->assertSee('<link rel="icon" type="image/png" sizes="192x192" href="'.$this->base.$logo->getUrl(Hotel::FAVICON).'">', false);
});

it('memakai favicon grup di situs grup dan hotel tanpa logo, serta menghormati batas host pada /favicon.ico', function (): void {
    $this->get('http://dominicgroups.test/')
        ->assertOk()
        ->assertSee('<link rel="icon" type="image/png" sizes="192x192" href="http://dominicgroups.test/favicon-group.png">', false);

    $this->get($this->base.'/')
        ->assertOk()
        ->assertSee('<link rel="icon" type="image/png" sizes="192x192" href="'.$this->base.'/favicon-group.png">', false);

    expect($this->get('http://dominicgroups.test/favicon.ico')->assertOk()->assertHeader('Content-Type', 'image/png')->getFile()->getPathname())
        ->toBe(public_path('favicon-group.png'));

    $this->get('http://tidak-dikenal.dominicgroups.test/favicon.ico')->assertNotFound();

    $this->hotel->domains()->create(['host' => 'alias.dominicgroups.test', 'is_primary' => false]);
    $this->get('http://alias.dominicgroups.test/favicon.ico')->assertRedirect($this->base.'/favicon.ico')->assertStatus(301);

    config(['site.indexable' => false]);
    $this->get($this->base.'/favicon.ico')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});
