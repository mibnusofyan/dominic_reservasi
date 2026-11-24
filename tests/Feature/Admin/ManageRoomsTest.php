<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use App\Http\Admin\Controllers\RoomController;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
    $this->hotel = Hotel::factory()->create(['code' => 'DM']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);
    $this->deluxe = roomTypeFor($this->hotel, 'Deluxe', 1);
    $this->suite = roomTypeFor($this->hotel, 'Suite', 2);

    Permission::findOrCreate('rooms.manage', 'staff');
    Role::findOrCreate('staf-kamar', 'staff')->syncPermissions(['rooms.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-kamar');
    $this->staff->hotels()->attach($this->hotel);
    $this->rooms = 'http://localhost/admin/rooms';
});

/**
 * Isian formulir kamar yang sah; kunci yang diberi null dihapus, seperti kotak centang yang tidak dicentang.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function roomForm(object $test, array $overrides = []): array
{
    return array_filter($overrides + [
        'name' => 'Deluxe Garden',
        'room_type_id' => (string) $test->deluxe->id,
        'description' => 'Menghadap taman.',
        'capacity' => '2',
        'bed_type' => 'twin',
        'base_price' => 'Rp450.000',
        'includes_breakfast' => '1',
        'allows_extrabed' => '1',
        'is_active' => '1',
    ], fn (mixed $value): bool => $value !== null);
}

/**
 * Nama kamar sebuah hotel menurut urutan tampil.
 *
 * @return list<string>
 */
function roomOrder(Hotel $hotel): array
{
    return Room::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->pluck('name')->all();
}

it('menampilkan kamar hotel aktif urut tampil, termasuk yang nonaktif', function (): void {
    $second = roomFor($this->hotel, ['name' => 'Suite Keluarga', 'room_type_id' => $this->suite->id, 'sort_order' => 2, 'capacity' => 4]);
    roomFor($this->hotel, ['name' => 'Deluxe Lama', 'room_type_id' => $this->deluxe->id, 'sort_order' => 1, 'is_active' => false, 'base_price' => 350_000]);
    roomFor($this->hotel, ['name' => 'Kamar Terhapus', 'room_type_id' => $this->deluxe->id, 'sort_order' => 3])->delete();
    roomFor($this->other, ['name' => 'Kamar Hotel Lain']);

    $this->actingAs($this->staff, 'staff')->get($this->rooms)
        ->assertOk()
        ->assertSee('<title>Kamar — Panel Admin</title>', false)
        ->assertSeeInOrder(['Deluxe Lama', 'Deluxe', 'Nonaktif', '2 tamu · Double', 'Rp350.000', 'Sarapan · Wifi',
            'Suite Keluarga', 'Suite', '4 tamu · Double'])
        ->assertDontSee('Kamar Terhapus')
        ->assertDontSee('Kamar Hotel Lain')
        ->assertSee('href="'.e('http://localhost/admin/rates?room='.$second->id).'"', false)
        ->assertSee('href="'.$this->rooms.'/'.$second->id.'/edit"', false)
        ->assertSee('<span class="sr-only">Naikkan Suite Keluarga</span>', false);
});

it('menambah kamar di akhir urutan, dengan nilai dari formulir', function (): void {
    roomFor($this->hotel, ['name' => 'Kamar Lama', 'room_type_id' => $this->deluxe->id, 'sort_order' => 4]);
    // Urutan hotel lain tidak dihitung.
    roomFor($this->other, ['name' => 'Kamar Hotel Lain', 'sort_order' => 9]);

    $response = $this->actingAs($this->staff, 'staff')->post($this->rooms, roomForm($this));

    $room = Room::query()->where('name', 'Deluxe Garden')->sole();
    $response->assertRedirect($this->rooms.'/'.$room->id.'/edit')
        ->assertSessionHas('status', 'Kamar ditambahkan. Isi harga dan jatahnya di kalender sebelum kamar ini bisa dipesan.');
    expect($room->only(['hotel_id', 'room_type_id', 'description', 'capacity', 'base_price', 'total_units', 'sort_order']))->toBe([
        'hotel_id' => $this->hotel->id,
        'room_type_id' => $this->deluxe->id,
        'description' => 'Menghadap taman.',
        'capacity' => 2,
        'base_price' => 450_000,
        'total_units' => 1,
        'sort_order' => 5,
    ])
        ->and($room->bed_type)->toBe(BedType::Twin)
        ->and([$room->includes_breakfast, $room->has_wifi, $room->is_smoking, $room->allows_extrabed, $room->is_active])
        ->toBe([true, false, false, true, true]);

    $this->actingAs($this->staff, 'staff')->get($this->rooms.'/create')
        ->assertOk()
        ->assertSee('<option value="'.$this->suite->id.'" >Suite</option>', false);
});

it('mengubah kamar, termasuk menonaktifkannya', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Deluxe Double', 'room_type_id' => $this->deluxe->id]);
    $update = $this->rooms.'/'.$room->id;

    $this->actingAs($this->staff, 'staff')
        ->put($update, roomForm($this, ['name' => 'Suite Taman', 'room_type_id' => (string) $this->suite->id, 'includes_breakfast' => null, 'is_active' => null, 'is_smoking' => '1', 'description' => '']))
        ->assertRedirect($update.'/edit')
        ->assertSessionHas('status', 'Kamar disimpan.');

    $room->refresh();
    expect([$room->name, $room->room_type_id, $room->description, $room->includes_breakfast, $room->is_smoking, $room->is_active])
        ->toBe(['Suite Taman', $this->suite->id, null, false, true, false]);

    // Setelah isian ditolak, kotak centang mengikuti isian yang dikirim, bukan nilai tersimpan.
    $this->actingAs($this->staff, 'staff')->from($update.'/edit')
        ->put($update, roomForm($this, ['capacity' => '0', 'includes_breakfast' => null, 'is_smoking' => null, 'is_active' => '1']));
    $page = (string) $this->actingAs($this->staff, 'staff')->get($update.'/edit')
        ->assertSee('Kapasitas harus antara 1 dan 20.')
        ->getContent();
    expect($page)->toMatch('/name="is_active" value="1" class="mt-0.5"\s+checked/')
        ->and($page)->not->toMatch('/name="is_smoking" value="1" class="mt-0.5"\s+checked/');
});

it('menolak isian kamar yang tidak sah', function (): void {
    $foreignType = roomTypeFor($this->other, 'Tipe Hotel Lain', 1);
    $post = fn (array $overrides) => $this->actingAs($this->staff, 'staff')->post($this->rooms, roomForm($this, $overrides));

    $post(['room_type_id' => (string) $foreignType->id])->assertSessionHasErrors(['room_type_id' => 'Tipe kamar yang dipilih tidak tersedia.']);
    $post(['bed_type' => 'single'])->assertSessionHasErrors(['bed_type' => 'Jenis kasur yang dipilih tidak tersedia.']);
    $post(['capacity' => '21'])->assertSessionHasErrors(['capacity' => 'Kapasitas harus antara 1 dan 20.']);
    $post(['base_price' => '-5'])->assertSessionHasErrors(['base_price' => 'Harga normal paling kecil 0.']);
    $post(['name' => ''])->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);
    $post(['name' => str_repeat('a', 81)])->assertSessionHasErrors('name');

    expect(Room::query()->count())->toBe(0);
});

it('memindahkan urutan kamar naik dan turun', function (): void {
    $a = roomFor($this->hotel, ['name' => 'A', 'sort_order' => 1]);
    roomFor($this->hotel, ['name' => 'B', 'sort_order' => 2]);
    $c = roomFor($this->hotel, ['name' => 'C', 'sort_order' => 3]);
    $gone = roomFor($this->hotel, ['name' => 'Terhapus', 'sort_order' => 4]);
    $gone->delete();

    $this->actingAs($this->staff, 'staff')->post($this->rooms.'/'.$c->id.'/move', ['direction' => 'up'])->assertRedirect($this->rooms);
    expect(roomOrder($this->hotel))->toBe(['A', 'C', 'B']);

    // Paling atas tidak bisa naik lagi, dan kembali tanpa galat; kamar yang sudah dihapus tidak ikut diurutkan.
    $this->actingAs($this->staff, 'staff')->post($this->rooms.'/'.$a->id.'/move', ['direction' => 'up'])->assertRedirect($this->rooms);
    $last = Room::query()->where('name', 'B')->sole();
    $this->actingAs($this->staff, 'staff')->post($this->rooms.'/'.$last->id.'/move', ['direction' => 'down'])->assertRedirect($this->rooms);
    expect(roomOrder($this->hotel))->toBe(['A', 'C', 'B'])
        ->and(Room::withTrashed()->find($gone->id)?->sort_order)->toBe(4);

    $page = (string) $this->actingAs($this->staff, 'staff')->get($this->rooms)->getContent();
    $button = fn (string $label): string => '/<button type="submit"\s+(disabled\s+)?class="[^"]*">\s*<span aria-hidden="true">.<\/span><span class="sr-only">'.$label.'<\/span>/u';
    $disabled = function (string $label) use ($page, $button): ?bool {
        return preg_match($button($label), $page, $match) === 1 ? ($match[1] ?? '') !== '' : null;
    };
    // Tombol naik di baris teratas dan tombol turun di baris terbawah tidak bisa ditekan.
    expect($disabled('Naikkan A'))->toBeTrue()
        ->and($disabled('Turunkan A'))->toBeFalse()
        ->and($disabled('Naikkan B'))->toBeFalse()
        ->and($disabled('Turunkan B'))->toBeTrue();
});

it('hanya menghapus kamar nonaktif yang tidak punya booking belum selesai', function (): void {
    $room = roomFor($this->hotel, ['name' => 'Deluxe Lama', 'room_type_id' => $this->deluxe->id]);
    $delete = fn (array $form = ['confirm' => '1']) => $this->actingAs($this->staff, 'staff')->delete($this->rooms.'/'.$room->id, $form);

    $this->actingAs($this->staff, 'staff')->get($this->rooms.'/'.$room->id.'/edit')->assertSee('Nonaktifkan kamar ini dulu');
    $delete([])->assertSessionHasErrors(['confirm' => 'Centang konfirmasi untuk menghapus kamar ini.']);
    $delete()->assertSessionHas('error', 'Nonaktifkan kamar ini dulu, supaya tidak bisa dipesan lagi, baru hapus.');

    $room->update(['is_active' => false]);
    $pending = bookNights($room, ['2026-12-20'], 1, BookingStatus::Pending);
    // Tidak menghalangi: sudah check-out hari ini, atau dibatalkan.
    bookNights($room, ['2026-12-09'], 1, BookingStatus::Paid);
    bookNights($room, ['2026-12-22'], 1, BookingStatus::Cancelled);

    $this->actingAs($this->staff, 'staff')->get($this->rooms.'/'.$room->id.'/edit')->assertSee('Kamar ini masih punya 1 booking yang belum selesai');
    $delete()->assertSessionHas('error', 'Kamar ini masih punya 1 booking yang belum selesai (menunggu bayar atau lunas, belum check-out). Hapus setelah booking itu selesai.');
    expect(Room::query()->find($room->id))->not->toBeNull();

    $pending->update(['status' => BookingStatus::Expired]);
    $this->actingAs($this->staff, 'staff')->get($this->rooms.'/'.$room->id.'/edit')->assertSee('Ya, hapus kamar Deluxe Lama');
    $delete()->assertRedirect($this->rooms)
        ->assertSessionHas('status', 'Kamar "Deluxe Lama" dihapus. Booking lamanya tetap menyimpan nama kamar ini.');

    expect(Room::query()->find($room->id))->toBeNull()
        ->and(Room::withTrashed()->find($room->id)?->trashed())->toBeTrue()
        ->and($pending->rooms()->sole()->room_name)->toBe('Deluxe Lama');
    $this->actingAs($this->staff, 'staff')->get($this->rooms.'/'.$room->id.'/edit')->assertNotFound();
});

it('hanya untuk kamar hotel aktif, oleh staf yang punya hak kamar', function (): void {
    $foreign = roomFor($this->other, ['name' => 'Kamar Hotel Lain', 'is_active' => false]);
    $url = $this->rooms.'/'.$foreign->id;

    $this->actingAs($this->staff, 'staff')->get($url.'/edit')->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put($url, roomForm($this))->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($url.'/move', ['direction' => 'up'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete($url, ['confirm' => '1'])->assertNotFound();
    expect($foreign->fresh()?->name)->toBe('Kamar Hotel Lain');

    $this->actingAs($this->staff, 'staff')->get('http://localhost/admin')
        ->assertSee('href="'.$this->rooms.'"', false);

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get($this->rooms)->assertForbidden();
    $this->actingAs($plain, 'staff')->post($this->rooms, roomForm($this))->assertForbidden();
    $this->actingAs($plain, 'staff')->get('http://localhost/admin')->assertDontSee('href="'.$this->rooms.'"', false);
});

it('mencatat penambahan, perubahan, dan penghapusan kamar di jejaknya', function (): void {
    $this->actingAs($this->staff, 'staff')->post($this->rooms, roomForm($this))->assertSessionHasNoErrors();
    $room = Room::query()->where('name', 'Deluxe Garden')->sole();
    $changed = roomForm($this, [
        'name' => 'Deluxe Taman', 'room_type_id' => (string) $this->suite->id, 'description' => 'Menghadap kolam.', 'capacity' => '3',
        'bed_type' => 'double', 'base_price' => '475.000', 'includes_breakfast' => null, 'has_wifi' => '1', 'is_smoking' => '1',
        'allows_extrabed' => null, 'is_active' => null,
    ]);

    $this->actingAs($this->staff, 'staff')->put($this->rooms.'/'.$room->id, $changed)->assertSessionHasNoErrors();
    // Menyimpan tanpa perubahan tidak menambah catatan.
    $this->actingAs($this->staff, 'staff')->put($this->rooms.'/'.$room->id, $changed)->assertSessionHasNoErrors();
    // Kamar yang ditambahkan dalam keadaan nonaktif tercatat begitu.
    $this->actingAs($this->staff, 'staff')->post($this->rooms, roomForm($this, ['name' => 'Standar Kota', 'is_active' => null]))
        ->assertSessionHasNoErrors();
    expect(Activity::query()->inLog(RoomController::LOG)->where('properties->label', 'Standar Kota')->sole()->getProperty('changes'))
        ->toBe(['Harga normal: Rp450.000', 'Nonaktif']);

    $entries = Activity::query()->inLog(RoomController::LOG)->forSubject($room)->orderBy('id')->get()
        ->map(fn (Activity $entry): array => [$entry->event, $entry->description, $entry->getProperty('label'), $entry->getProperty('hotel_id'), $entry->getProperty('changes'), $entry->causer_id])
        ->all();
    expect($entries)->toBe([
        ['created', 'Kamar ditambahkan', 'Deluxe Garden', $this->hotel->id, ['Harga normal: Rp450.000', 'Aktif'], $this->staff->id],
        ['updated', 'Data kamar diubah', 'Deluxe Taman', $this->hotel->id, [
            'Nama: Deluxe Garden → Deluxe Taman', 'Tipe kamar: Deluxe → Suite', 'Deskripsi diubah', 'Kapasitas: 2 orang → 3 orang',
            'Jenis kasur: Twin → Double', 'Harga normal: Rp450.000 → Rp475.000', 'Tanpa sarapan', 'Dengan wifi', 'Boleh merokok',
            'Tanpa extrabed', 'Dinonaktifkan',
        ], $this->staff->id],
    ]);

    // Halaman kamar menampilkan riwayat kamar itu saja, terbaru lebih dulu, dengan waktu dan pelakunya. Nama kamarnya tidak
    // diulang di setiap catatan.
    $this->actingAs($this->staff, 'staff')->get($this->rooms.'/'.$room->id.'/edit')->assertOk()
        ->assertSeeInOrder(['Riwayat perubahan', 'Data kamar diubah', 'Harga normal: Rp450.000 → Rp475.000', '10 Desember 2026, 09:00',
            $this->staff->fullName(), 'Kamar ditambahkan', 'Harga normal: Rp450.000'])
        ->assertDontSee('Kamar ditambahkan: ');

    // Kamar nonaktif tanpa booking bisa dihapus, dan penghapusannya ikut tercatat.
    $this->actingAs($this->staff, 'staff')->delete($this->rooms.'/'.$room->id, ['confirm' => '1'])->assertRedirect($this->rooms);
    $deleted = Activity::query()->inLog(RoomController::LOG)->latest('id')->firstOrFail();
    expect([$deleted->event, $deleted->description, $deleted->getProperty('label'), $deleted->getProperty('changes')])
        ->toBe(['deleted', 'Kamar dihapus', 'Deluxe Taman', null]);
});
