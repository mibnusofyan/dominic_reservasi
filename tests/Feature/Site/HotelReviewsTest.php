<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Member\Member;
use App\Domain\Member\ReviewStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    // Hari ini 15 November 2026: booking ulasan menginap pada 4 November 2026.
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00:00'));
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->withDomain('dua.dominicgroups.test')->create(['name' => 'Hotel Dua']);
    $this->room = roomFor($this->hotel);
});

it('menampilkan ulasan yang sudah ditampilkan staf di beranda hotel, dengan nama tamu yang disingkat', function (): void {
    $budi = Member::factory()->create(['first_name' => 'Budi', 'last_name' => 'Santoso']);
    reviewFor($this->room, 5, ReviewStatus::Published, ['comment' => "Kamar bersih.\nStaf ramah.", 'reply' => 'Terima kasih, Pak Budi.'], $budi);
    reviewFor($this->room, 3, ReviewStatus::Published, ['comment' => null], Member::factory()->create(['first_name' => 'Siti', 'last_name' => null]));
    reviewFor($this->room, 1, ReviewStatus::Pending, ['comment' => 'Belum dimoderasi.']);
    reviewFor($this->room, 2, ReviewStatus::Hidden, ['comment' => 'Disembunyikan hotel.']);
    reviewFor(roomFor($this->other, ['name' => 'Kamar Dua']), 4, ReviewStatus::Published, ['comment' => 'Ulasan hotel lain.']);

    $html = $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSee('Kata tamu tentang kami')
        // Terbaru lebih dulu.
        ->assertSeeInOrder(['Penilaian 3 dari 5', 'Siti', 'Menginap November 2026',
            'Penilaian 5 dari 5', "Kamar bersih.\nStaf ramah.", 'Budi S.', 'Menginap November 2026', 'Balasan dari Hotel Satu', 'Terima kasih, Pak Budi.'])
        ->assertDontSee('Budi Santoso')
        ->assertDontSee('Belum dimoderasi.')
        ->assertDontSee('Disembunyikan hotel.')
        ->assertDontSee('Ulasan hotel lain.')
        ->getContent();

    // Bintang memakai label, bukan hanya simbol, dan ulasan tanpa balasan tidak punya bagian balasan.
    $section = Str::after($html, 'id="ulasan"');
    expect($section)->toContain('role="img" aria-label="Penilaian 5 dari 5"')
        ->and(substr_count($section, 'Balasan dari Hotel Satu'))->toBe(1);
});

it('memakai judul bagian ulasan dari konten beranda dan tidak menampilkan bagian itu tanpa ulasan tampil', function (): void {
    reviewFor($this->room, 4, ReviewStatus::Pending, ['comment' => 'Masih menunggu.']);
    HotelContent::query()->create(['hotel_id' => $this->hotel->id, 'section_titles' => ['review' => ['id' => 'Cerita tamu kami']]]);

    $this->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertDontSee('Cerita tamu kami')
        ->assertDontSee('id="ulasan"', false);

    reviewFor($this->room, 4, ReviewStatus::Published, ['comment' => 'Menginap nyaman.']);
    $this->get('http://satu.dominicgroups.test/')
        ->assertSee('Cerita tamu kami')
        ->assertDontSee('Kata tamu tentang kami')
        ->assertSee('Menginap nyaman.');
});

it('menampilkan enam ulasan terbaru dan memotong komentar serta balasan yang panjang', function (): void {
    foreach (range(1, 7) as $number) {
        reviewFor($this->room, 4, ReviewStatus::Published, ['comment' => 'Ulasan nomor '.$number.'.']);
    }
    reviewFor($this->room, 5, ReviewStatus::Published, ['comment' => str_repeat('a', 301), 'reply' => str_repeat('b', 301)]);

    $this->get('http://satu.dominicgroups.test/')
        ->assertSee('Ulasan nomor 7.')
        ->assertSee('Ulasan nomor 3.')
        ->assertDontSee('Ulasan nomor 2.')
        ->assertDontSee('Ulasan nomor 1.')
        ->assertSee(str_repeat('a', 300).'...')
        ->assertDontSee(str_repeat('a', 301))
        ->assertSee(str_repeat('b', 300).'...')
        ->assertDontSee(str_repeat('b', 301));
});

it('menampilkan komentar sebagai teks biasa', function (): void {
    reviewFor($this->room, 5, ReviewStatus::Published, ['comment' => 'Kamar <b>terbaik</b> <3', 'reply' => '<script>alert(1)</script>']);

    $this->get('http://satu.dominicgroups.test/')
        ->assertSee('Kamar &lt;b&gt;terbaik&lt;/b&gt; &lt;3', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<b>terbaik</b>', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('menampilkan bagian ulasan dalam bahasa Inggris', function (): void {
    reviewFor($this->room, 4, ReviewStatus::Published, ['comment' => 'Great stay.', 'reply' => 'Thank you.'], Member::factory()->create(['first_name' => null, 'last_name' => null]));

    $this->withSession(['locale' => 'en'])->get('http://satu.dominicgroups.test/')
        ->assertOk()
        ->assertSeeInOrder(['What guests say about us', 'Rated 4 out of 5', 'Great stay.', 'Guest', 'Stayed November 2026', 'Reply from Hotel Satu', 'Thank you.']);
});

it('menyingkat nama tamu untuk ulasan', function (?string $first, ?string $last, string $expected): void {
    expect(Member::factory()->make(['first_name' => $first, 'last_name' => $last])->publicName())->toBe($expected);
})->with([
    'nama depan dan belakang' => ['Budi', 'Santoso', 'Budi S.'],
    'nama lengkap di nama depan' => ['Budi Santoso', null, 'Budi S.'],
    'tiga kata' => ['Muhammad Rizky', 'pratama', 'Muhammad P.'],
    'satu kata' => ['Budi', null, 'Budi'],
    'spasi berlebih' => ['  Siti  ', '  ', 'Siti'],
    'hanya nama belakang' => [null, 'Wijaya', 'Wijaya'],
    'huruf di luar ASCII' => ['Ömer', 'çelik', 'Ömer Ç.'],
    'tanpa nama' => [null, null, 'Tamu'],
]);
