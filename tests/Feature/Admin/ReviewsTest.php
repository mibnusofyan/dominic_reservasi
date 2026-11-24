<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Domain\Staff\Staff;
use App\Http\Admin\Controllers\ReviewController;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua', 'code' => 'DUA']);
    $this->room = roomFor($this->hotel);
    $this->otherRoom = roomFor($this->other, ['name' => 'Kamar Dua']);

    // Data impor tidak punya hak ulasan; permission ini baru dan diberikan lewat role.
    Permission::findOrCreate('reviews.manage', 'staff');
    Role::findOrCreate('staf-ulasan', 'staff')->syncPermissions(['reviews.manage']);
    $this->staff = Staff::factory()->create(['first_name' => 'Sinta', 'last_name' => 'Resepsionis']);
    $this->staff->assignRole('staf-ulasan');
    $this->staff->hotels()->attach($this->hotel);
});

it('menampilkan ulasan hotel aktif terbaru lebih dulu, dengan jumlah per status', function (): void {
    $budi = Member::factory()->create(['first_name' => 'Budi', 'last_name' => 'Santoso']);
    $published = reviewFor($this->room, 5, ReviewStatus::Published, ['comment' => 'Sarapannya enak.', 'published_at' => '2026-11-01 09:00:00']);
    $hidden = reviewFor($this->room, 2, ReviewStatus::Hidden, ['comment' => 'AC berisik.']);
    reviewFor($this->room, 3);
    $pending = reviewFor($this->room, 4, attributes: ['comment' => "Kamar bersih.\nStaf ramah."], member: $budi);
    reviewFor($this->otherRoom, 1, attributes: ['comment' => 'Ulasan hotel lain.']);

    $html = $this->actingAs($this->staff, 'staff')->get('/admin/reviews')
        ->assertOk()
        ->assertSee('<title>Ulasan — Panel Admin</title>', false)
        ->assertSee('2 ulasan menunggu moderasi.')
        ->assertSeeInOrder(['Semua (4)', 'Menunggu moderasi (2)', 'Tampil (1)', 'Disembunyikan (1)'])
        ->assertSee('aria-current="page" >Semua (4)</a>', false)
        ->assertSeeInOrder(['4 dari 5', 'Baik', 'Menunggu moderasi', "Kamar bersih.\nStaf ramah.", 'Budi Santoso',
            '3 dari 5', 'Cukup', 'Tanpa komentar.',
            '2 dari 5', 'Kurang', 'Disembunyikan', 'AC berisik.',
            '5 dari 5', 'Sangat baik', 'Tampil', 'Sarapannya enak.', 'pertama tampil 1 Nov 2026'])
        ->assertSee($pending->booking->code)
        // Staf ini tidak punya hak booking, jadi kode booking bukan tautan.
        ->assertDontSee('href="'.route('admin.bookings.show', ['code' => $pending->booking->code]).'"', false)
        ->assertDontSee('Ulasan hotel lain.')
        ->getContent();

    // Tombol mengikuti status: ulasan tampil hanya bisa disembunyikan, ulasan tersembunyi hanya bisa ditampilkan.
    $card = fn (Review $review): string => Str::before(Str::after($html, 'id="ulasan-'.$review->id.'"'), 'Simpan balasan');
    expect($card($pending))->toContain('>Menunggu moderasi<')->toContain('/publish"')->toContain('/hide"')
        ->and($card($published))->toContain('>Tampil<')->not->toContain('/publish"')->toContain('/hide"')
        ->and($card($hidden))->toContain('>Disembunyikan<')->toContain('/publish"')->not->toContain('/hide"');
});

it('menyaring ulasan menurut status', function (): void {
    reviewFor($this->room, 5, ReviewStatus::Published, ['comment' => 'Ulasan tampil.']);
    reviewFor($this->room, 4, attributes: ['comment' => 'Ulasan baru.']);
    $list = fn (string $query) => $this->actingAs($this->staff, 'staff')->get('/admin/reviews'.$query)->assertOk();

    $list('?status=pending')->assertSee('Ulasan baru.')->assertDontSee('Ulasan tampil.')
        ->assertSee('aria-current="page" >Menunggu moderasi (1)</a>', false);
    $list('?status=published')->assertSee('Ulasan tampil.')->assertDontSee('Ulasan baru.');
    $list('?status=hidden')->assertSee('Tidak ada ulasan dengan status ini.');
    // Status yang tidak dikenal diabaikan.
    $list('?status=semua')->assertSee('Ulasan tampil.')->assertSee('Ulasan baru.');

    Review::query()->delete();
    $list('')->assertSee('Belum ada ulasan untuk hotel ini.')->assertDontSee('menunggu moderasi.');
});

it('membagi daftar ulasan per 25', function (): void {
    foreach (range(1, 26) as $number) {
        reviewFor($this->room, 4, attributes: ['comment' => sprintf('Ulasan nomor %02d.', $number)]);
    }

    $this->actingAs($this->staff, 'staff')->get('/admin/reviews')
        ->assertSee('Ulasan nomor 26.')
        ->assertSee('Ulasan nomor 02.')
        ->assertDontSee('Ulasan nomor 01.')
        ->assertSee('page=2', false);
    $this->actingAs($this->staff, 'staff')->get('/admin/reviews?page=2')
        ->assertSee('Ulasan nomor 01.')
        ->assertDontSee('Ulasan nomor 02.');
});

it('menampilkan dan menyembunyikan ulasan, dengan waktu pertama tampil yang tetap', function (): void {
    $this->freezeSecond();
    $review = reviewFor($this->room, 4);

    $this->actingAs($this->staff, 'staff')->from('/admin/reviews?status=pending')->post('/admin/reviews/'.$review->id.'/publish')
        ->assertRedirect('/admin/reviews?status=pending#ulasan-'.$review->id)
        ->assertSessionHas('status', 'Ulasan ditampilkan di beranda hotel.');
    $firstShown = now()->toDateTimeString();
    expect($review->fresh()?->status)->toBe(ReviewStatus::Published)
        ->and($review->fresh()?->published_at?->toDateTimeString())->toBe($firstShown);

    $this->travel(2)->days();
    $this->actingAs($this->staff, 'staff')->from('/admin/reviews')->post('/admin/reviews/'.$review->id.'/hide')
        ->assertRedirect('/admin/reviews#ulasan-'.$review->id)
        ->assertSessionHas('status', 'Ulasan disembunyikan dari situs.');
    expect($review->fresh()?->status)->toBe(ReviewStatus::Hidden)
        ->and($review->fresh()?->published_at?->toDateTimeString())->toBe($firstShown);

    $this->actingAs($this->staff, 'staff')->from('/admin/reviews')->post('/admin/reviews/'.$review->id.'/publish');
    expect($review->fresh()?->status)->toBe(ReviewStatus::Published)
        ->and($review->fresh()?->published_at?->toDateTimeString())->toBe($firstShown);
});

it('kembali ke daftar ulasan bila halaman sebelumnya tidak diketahui', function (): void {
    $review = reviewFor($this->room, 4);

    $this->actingAs($this->staff, 'staff')->post('/admin/reviews/'.$review->id.'/publish')
        ->assertRedirect(route('admin.reviews.index').'#ulasan-'.$review->id);
});

it('menyimpan, mengubah, dan menghapus balasan hotel', function (): void {
    $this->freezeSecond();
    $review = reviewFor($this->room, 3, ReviewStatus::Published);
    $reply = fn (Staff $staff, ?string $text) => $this->actingAs($staff, 'staff')->from('/admin/reviews')
        ->put('/admin/reviews/'.$review->id.'/reply', ['form' => 'review-'.$review->id, 'reply' => $text]);

    $reply($this->staff, "  Terima kasih atas masukannya.\nKami perbaiki AC-nya.  ")
        ->assertRedirect('/admin/reviews#ulasan-'.$review->id)
        ->assertSessionHas('status', 'Balasan disimpan.');
    expect($review->fresh()?->only(['reply', 'replied_by']))
        ->toBe(['reply' => "Terima kasih atas masukannya.\nKami perbaiki AC-nya.", 'replied_by' => $this->staff->id])
        ->and($review->fresh()?->replied_at?->toDateTimeString())->toBe(now()->toDateTimeString());
    $this->actingAs($this->staff, 'staff')->get('/admin/reviews')
        ->assertSee("Terima kasih atas masukannya.\nKami perbaiki AC-nya.</textarea>", false)
        ->assertSee('Dibalas Sinta Resepsionis pada '.now()->translatedFormat('j M Y, H:i'));

    // Diubah staf lain: staf dan waktu balasan terakhir yang tercatat.
    $this->travel(1)->hours();
    $colleague = Staff::factory()->create(['first_name' => 'Rudi', 'last_name' => 'Manajer']);
    $colleague->assignRole('staf-ulasan');
    $colleague->hotels()->attach($this->hotel);
    $reply($colleague, 'Terima kasih, AC sudah diganti.')->assertSessionHas('status', 'Balasan disimpan.');
    expect($review->fresh()?->only(['reply', 'replied_by']))->toBe(['reply' => 'Terima kasih, AC sudah diganti.', 'replied_by' => $colleague->id])
        ->and($review->fresh()?->replied_at?->toDateTimeString())->toBe(now()->toDateTimeString());

    // Dikosongkan: balasan dihapus.
    $reply($this->staff, '   ')->assertSessionHas('status', 'Balasan dihapus.');
    expect($review->fresh()?->only(['reply', 'replied_by', 'replied_at']))->toBe(['reply' => null, 'replied_by' => null, 'replied_at' => null]);
    $this->actingAs($this->staff, 'staff')->get('/admin/reviews')->assertDontSee('Dibalas ');
});

it('menampilkan galat balasan hanya di kartu ulasannya', function (): void {
    $first = reviewFor($this->room, 4, attributes: ['reply' => 'Balasan lama.']);
    $second = reviewFor($this->room, 5);
    $tooLong = str_repeat('a', 2001);

    // Galatnya diperiksa dari halaman berikutnya saja: membaca sesi di antara kedua request mengosongkan galat di halaman.
    $this->actingAs($this->staff, 'staff')->from('/admin/reviews')
        ->put('/admin/reviews/'.$first->id.'/reply', ['form' => 'review-'.$first->id, 'reply' => $tooLong])
        ->assertRedirect('/admin/reviews');
    expect($first->fresh()?->reply)->toBe('Balasan lama.');

    $html = $this->actingAs($this->staff, 'staff')->get('/admin/reviews')
        ->assertSee('<p id="reply-'.$first->id.'-error" class="mt-1 text-sm text-red-700">Balasan paling banyak 2.000 karakter.</p>', false)
        ->assertSee('aria-describedby="reply-'.$first->id.'-hint reply-'.$first->id.'-error"', false)
        ->assertSee('aria-describedby="reply-'.$second->id.'-hint"', false)
        ->assertDontSee('id="reply-'.$second->id.'-error"', false)
        ->getContent();
    expect(Str::before(Str::after($html, 'id="ulasan-'.$first->id.'"'), 'Simpan balasan'))->toContain($tooLong.'</textarea>');
});

it('menautkan kode booking bagi staf yang punya hak booking', function (): void {
    Permission::findOrCreate('bookings.manage', 'staff');
    $this->staff->givePermissionTo('bookings.manage');
    $review = reviewFor($this->room, 4);

    $this->actingAs($this->staff, 'staff')->get('/admin/reviews')
        ->assertSee('href="'.route('admin.bookings.show', ['code' => $review->booking->code]).'"', false);
});

it('menjawab 404 untuk ulasan hotel lain dan meminta hak ulasan', function (): void {
    $foreign = reviewFor($this->otherRoom, 1);
    $this->actingAs($this->staff, 'staff')->post('/admin/reviews/'.$foreign->id.'/publish')->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post('/admin/reviews/'.$foreign->id.'/hide')->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put('/admin/reviews/'.$foreign->id.'/reply', ['reply' => 'Balasan'])->assertNotFound();
    expect($foreign->fresh()?->only(['status', 'reply']))->toBe(['status' => ReviewStatus::Pending, 'reply' => null]);

    $review = reviewFor($this->room, 4);
    $menu = 'href="'.route('admin.reviews.index').'"';
    $without = Staff::factory()->create();
    $without->hotels()->attach($this->hotel);
    $this->actingAs($without, 'staff')->get('/admin/reviews')->assertForbidden();
    $this->actingAs($without, 'staff')->post('/admin/reviews/'.$review->id.'/publish')->assertForbidden();
    $this->actingAs($without, 'staff')->post('/admin/reviews/'.$review->id.'/hide')->assertForbidden();
    $this->actingAs($without, 'staff')->put('/admin/reviews/'.$review->id.'/reply', ['reply' => 'Balasan'])->assertForbidden();
    $this->actingAs($without, 'staff')->get('/admin')->assertOk()->assertDontSee($menu, false);
    $this->actingAs($this->staff, 'staff')->get('/admin')->assertOk()->assertSee($menu, false);
    expect($review->fresh()?->status)->toBe(ReviewStatus::Pending);

    // Staf yang belum ditugaskan ke hotel mana pun tidak punya hotel aktif.
    $unassigned = Staff::factory()->create();
    $unassigned->assignRole('staf-ulasan');
    $this->actingAs($unassigned, 'staff')->get('/admin/reviews')->assertForbidden();
});

it('mencatat moderasi dan balasan ulasan beserta pelakunya', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:15'));
    $review = reviewFor($this->room, 5);
    $untouched = reviewFor($this->room, 4);
    $colleague = Staff::factory()->create(['first_name' => 'Budi', 'last_name' => 'Manajer']);
    $colleague->assignRole('staf-ulasan');
    $colleague->hotels()->attach($this->hotel);
    $url = '/admin/reviews/'.$review->id;
    $reply = fn (string $text): array => ['form' => 'review-'.$review->id, 'reply' => $text];

    $this->actingAs($this->staff, 'staff')->post($url.'/publish')->assertSessionHasNoErrors();
    // Ulasan yang sudah tampil dan balasan yang sama tidak dicatat lagi.
    $this->actingAs($this->staff, 'staff')->post($url.'/publish');
    $this->actingAs($this->staff, 'staff')->put($url.'/reply', $reply('Terima kasih.'));
    $this->actingAs($this->staff, 'staff')->put($url.'/reply', $reply('Terima kasih.'));
    $this->travel(5)->minutes();
    $this->actingAs($colleague, 'staff')->post($url.'/hide');
    $this->actingAs($colleague, 'staff')->post($url.'/hide');
    // Menghapus balasan bukan moderasi, jadi kartu ulasan tetap menyebut siapa yang menyembunyikannya.
    $this->travel(5)->minutes();
    $this->actingAs($this->staff, 'staff')->put($url.'/reply', $reply(''));
    // Menghapus balasan yang sudah kosong juga tidak dicatat.
    $this->actingAs($this->staff, 'staff')->put($url.'/reply', $reply(''));

    $code = $review->booking->code;
    $entries = Activity::query()->inLog(ReviewController::LOG)->orderBy('id')->get()
        ->map(fn (Activity $entry): array => [$entry->event, $entry->description, $entry->getProperty('label'), $entry->getProperty('hotel_id'), $entry->causer_id])
        ->all();
    expect($entries)->toBe([
        ['published', 'Ulasan ditampilkan', $code, $this->hotel->id, $this->staff->id],
        ['replied', 'Balasan disimpan', $code, $this->hotel->id, $this->staff->id],
        ['hidden', 'Ulasan disembunyikan', $code, $this->hotel->id, $colleague->id],
        ['reply_removed', 'Balasan dihapus', $code, $this->hotel->id, $this->staff->id],
    ]);

    // Kartu ulasan menyebut moderasi terakhirnya; ulasan yang belum dimoderasi tidak.
    $html = $this->actingAs($this->staff, 'staff')->get('/admin/reviews')->assertOk()->getContent();
    $card = fn (Review $item): string => Str::before(Str::after($html, 'id="ulasan-'.$item->id.'"'), '</li>');
    expect($card($review))->toContain('Disembunyikan oleh Budi Manajer pada 10 Des 2026, 09:20')
        ->and($card($untouched))->not->toContain(' oleh ');
});
