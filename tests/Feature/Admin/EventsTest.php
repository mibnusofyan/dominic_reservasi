<?php

declare(strict_types=1);

use App\Domain\Catalog\Event;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost', 'dominicgroups.test']]);
    Storage::fake('public');
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['code' => 'DM', 'name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);

    Permission::findOrCreate('events.manage', 'staff');
    Role::findOrCreate('staf-event', 'staff')->syncPermissions(['events.manage']);
    $this->staff = Staff::factory()->create(['first_name' => 'Rina', 'last_name' => 'Humas']);
    $this->staff->assignRole('staf-event');
    $this->staff->hotels()->attach($this->hotel);
    $this->events = 'http://localhost/admin/events';
});

/**
 * @param  array<string, mixed>  $attributes
 */
function eventFor(Hotel $hotel, string $title, array $attributes = []): Event
{
    return Event::query()->create($attributes + ['hotel_id' => $hotel->id, 'title' => $title]);
}

it('menampilkan event hotel aktif, tanggal terbaru lebih dulu dan tanpa tanggal di akhir', function (): void {
    eventFor($this->hotel, 'Berita tanpa tanggal');
    eventFor($this->hotel, 'Malam tahun baru', ['starts_on' => '2026-12-31', 'ends_on' => '2027-01-01', 'created_by' => $this->staff->id]);
    eventFor($this->hotel, 'Lomba anak', ['starts_on' => '2026-12-05', 'ends_on' => '2026-12-05']);
    eventFor($this->other, 'Event hotel lain', ['starts_on' => '2027-02-01']);

    $this->actingAs($this->staff, 'staff')->get($this->events)
        ->assertOk()
        ->assertSee('<title>Event — Panel Admin</title>', false)
        ->assertSeeInOrder(['Malam tahun baru', '31 Des 2026 – 1 Jan 2027', 'Dibuat oleh Rina Humas', 'Lomba anak', '5 Des 2026', 'Berita tanpa tanggal', 'Tanpa tanggal'])
        ->assertDontSee('Event hotel lain')
        ->assertSee('Tambah event');
});

it('menambah event dengan pembuatnya, lalu tampil di situs', function (): void {
    $this->actingAs($this->staff, 'staff')->post($this->events, [
        'title' => 'Malam tahun baru',
        'content' => "Makan malam bersama.\nMusik langsung.",
        'starts_on' => '2026-12-31',
        'ends_on' => '2027-01-01',
        'image' => UploadedFile::fake()->image('tahun-baru.jpg', 800, 600),
    ])->assertRedirect($this->events)->assertSessionHas('status', 'Event ditambahkan.');

    $event = Event::query()->sole();
    expect([$event->hotel_id, $event->created_by, $event->starts_on?->toDateString(), $event->ends_on?->toDateString(), $event->content])
        ->toBe([$this->hotel->id, $this->staff->id, '2026-12-31', '2027-01-01', "Makan malam bersama.\nMusik langsung."])
        ->and($event->getFirstMedia('image')?->name)->toBe('tahun-baru');

    $this->get('http://satu.dominicgroups.test/events')->assertOk()->assertSee('Malam tahun baru')->assertSee('tahun-baru-thumb.webp');
    $this->get('http://satu.dominicgroups.test/events/'.$event->urlKey())->assertOk()->assertSee('Musik langsung.');

    // Tanggal dan gambar boleh dikosongkan.
    $this->actingAs($this->staff, 'staff')->post($this->events, ['title' => 'Berita singkat'])->assertSessionHasNoErrors();
    expect(Event::query()->where('title', 'Berita singkat')->sole()->starts_on)->toBeNull();
});

it('menolak isian event yang tidak sah', function (): void {
    $post = fn (array $form) => $this->actingAs($this->staff, 'staff')->post($this->events, $form);

    $post(['title' => ''])->assertSessionHasErrors(['title' => 'Judul wajib diisi.']);
    $post(['title' => 'Mundur', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-09'])
        ->assertSessionHasErrors(['ends_on' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
    $post(['title' => 'Format', 'starts_on' => '10/12/2026'])->assertSessionHasErrors('starts_on');
    $post(['title' => 'Panjang', 'content' => str_repeat('a', 10001)])->assertSessionHasErrors(['content' => 'Isi paling banyak 10000 karakter.']);
    $post(['title' => 'Berkas', 'image' => UploadedFile::fake()->create('acara.pdf', 50, 'application/pdf')])->assertSessionHasErrors(['image' => 'Berkas itu bukan gambar.']);

    expect(Event::query()->count())->toBe(0);
});

it('mengubah event tanpa mengganti pembuatnya, mengganti gambar, dan menghapus gambarnya', function (): void {
    $creator = Staff::factory()->create();
    $event = eventFor($this->hotel, 'Lama', ['starts_on' => '2026-12-05', 'created_by' => $creator->id]);
    $event->addMedia(UploadedFile::fake()->image('lama.jpg', 40, 30))->toMediaCollection('image');
    $old = $event->getFirstMedia('image');
    $url = $this->events.'/'.$event->id;

    $this->actingAs($this->staff, 'staff')->get($url.'/edit')->assertOk()->assertSee('value="2026-12-05"', false);
    $this->actingAs($this->staff, 'staff')->put($url, ['title' => 'Baru', 'starts_on' => '2026-12-06', 'ends_on' => '', 'content' => 'Isi baru'])
        ->assertRedirect($url.'/edit')->assertSessionHas('status', 'Event disimpan.');
    $event->refresh();
    expect([$event->title, $event->starts_on?->toDateString(), $event->ends_on, $event->content, $event->created_by])
        ->toBe(['Baru', '2026-12-06', null, 'Isi baru', $creator->id])
        ->and($event->getMedia('image')->modelKeys())->toBe([$old?->id]);

    $this->actingAs($this->staff, 'staff')->put($url, ['title' => 'Baru', 'image' => UploadedFile::fake()->image('ganti.jpg', 40, 30)]);
    expect($event->fresh()?->getMedia('image')->pluck('name')->all())->toBe(['ganti']);
    Storage::disk('public')->assertMissing($old?->getPathRelativeToRoot() ?? '');

    $this->actingAs($this->staff, 'staff')->put($url, ['title' => 'Baru', 'remove_image' => '1']);
    expect($event->fresh()?->getMedia('image'))->toHaveCount(0);
});

it('menghapus event beserta gambarnya', function (): void {
    $event = eventFor($this->hotel, 'Lama');
    $path = $event->addMedia(UploadedFile::fake()->image('lama.jpg', 40, 30))->toMediaCollection('image')->getPathRelativeToRoot();

    $this->actingAs($this->staff, 'staff')->get($this->events.'/'.$event->id.'/edit')->assertSee('Ya, hapus event');
    $this->actingAs($this->staff, 'staff')->delete($this->events.'/'.$event->id)
        ->assertRedirect($this->events)->assertSessionHas('status', 'Event dihapus.');

    expect(Event::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
});

it('hanya untuk event hotel aktif, oleh staf yang punya hak event', function (): void {
    $foreign = eventFor($this->other, 'Event hotel lain');
    $url = $this->events.'/'.$foreign->id;

    $this->actingAs($this->staff, 'staff')->get($url.'/edit')->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put($url, ['title' => 'Diambil'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete($url)->assertNotFound();
    expect($foreign->fresh()?->title)->toBe('Event hotel lain');

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get($this->events)->assertForbidden();
    $this->actingAs($plain, 'staff')->post($this->events, ['title' => 'Baru'])->assertForbidden();
    $this->actingAs($plain, 'staff')->get('http://localhost/admin')->assertDontSee('href="'.$this->events.'"', false);
    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin')->assertSee('href="'.$this->events.'"', false);
});
