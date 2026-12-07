<?php

declare(strict_types=1);

use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->hotel = Hotel::factory()->create(['code' => 'DM']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);

    Permission::findOrCreate('rooms.manage', 'staff');
    Role::findOrCreate('staf-kamar', 'staff')->syncPermissions(['rooms.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-kamar');
    $this->staff->hotels()->attach($this->hotel);
    $this->types = 'http://localhost/admin/room-types';
});

/**
 * Nama tipe kamar sebuah hotel menurut urutan tampil.
 *
 * @return list<string>
 */
function typeOrder(Hotel $hotel): array
{
    return RoomType::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->pluck('name')->all();
}

it('menampilkan tipe kamar hotel aktif urut tampil, beserta jumlah kamarnya', function (): void {
    $deluxe = roomTypeFor($this->hotel, 'Deluxe', 2);
    $suite = roomTypeFor($this->hotel, 'Suite', 1);
    $family = roomTypeFor($this->hotel, 'Family', 3);
    roomTypeFor($this->other, 'Tipe Hotel Lain', 1);
    roomFor($this->hotel, ['room_type_id' => $deluxe->id, 'name' => 'Deluxe Twin']);
    roomFor($this->hotel, ['room_type_id' => $deluxe->id, 'name' => 'Deluxe Double']);
    roomFor($this->hotel, ['room_type_id' => $suite->id, 'name' => 'Suite Lama'])->delete();

    $this->actingAs($this->staff, 'staff')->get($this->types)
        ->assertOk()
        ->assertSee('<title>Tipe kamar — Panel Admin</title>', false)
        ->assertSeeInOrder(['value="Suite"', 'value="Deluxe"', 'value="Family"'], false)
        ->assertDontSee('Tipe Hotel Lain')
        ->assertSeeInOrder(['0 kamar', 'dan 1 kamar yang sudah dihapus', '2 kamar', '0 kamar'])
        // Hanya tipe yang tidak dipakai kamar mana pun yang bisa dihapus, dan penghapusannya dikonfirmasi dulu.
        ->assertSee('action="'.$this->types.'/'.$family->id.'"', false)
        ->assertSeeInOrder(['<summary', 'Hapus<span class="sr-only"> tipe Family</span></summary>', 'Ya, hapus tipe Family</button>'], false)
        ->assertDontSee('tipe Deluxe</span>', false)
        ->assertDontSee('tipe Suite</span>', false)
        ->assertDontSee('Ya, hapus tipe Deluxe')
        ->assertDontSee('Ya, hapus tipe Suite');
});

it('menambah tipe kamar di akhir urutan, dengan nama unik per hotel', function (): void {
    roomTypeFor($this->hotel, 'Deluxe', 5);
    roomTypeFor($this->other, 'Suite', 1);

    $this->actingAs($this->staff, 'staff')->post($this->types, ['form' => 'create', 'name' => 'Suite'])
        ->assertRedirect($this->types)
        ->assertSessionHas('status', 'Tipe kamar "Suite" ditambahkan.');
    expect(RoomType::query()->where('hotel_id', $this->hotel->id)->where('name', 'Suite')->sole()->sort_order)->toBe(6);

    $this->actingAs($this->staff, 'staff')->post($this->types, ['name' => 'deluxe'])
        ->assertSessionHasErrorsIn('create', ['name' => 'Tipe kamar dengan nama itu sudah ada di hotel ini.']);
    $this->actingAs($this->staff, 'staff')->post($this->types, ['name' => ''])
        ->assertSessionHasErrorsIn('create', ['name' => 'Nama wajib diisi.']);
    $this->actingAs($this->staff, 'staff')->post($this->types, ['name' => str_repeat('a', 51)])
        ->assertSessionHasErrorsIn('create', 'name');

    expect(typeOrder($this->hotel))->toBe(['Deluxe', 'Suite']);
});

it('mengganti nama tipe kamar', function (): void {
    $deluxe = roomTypeFor($this->hotel, 'Deluxe', 1);
    roomTypeFor($this->hotel, 'Suite', 2);

    $this->actingAs($this->staff, 'staff')->put($this->types.'/'.$deluxe->id, ['name' => 'Deluxe Room'])
        ->assertRedirect($this->types)
        ->assertSessionHas('status', 'Nama tipe kamar disimpan.');
    // Namanya sendiri tidak dihitung sebagai nama ganda.
    $this->actingAs($this->staff, 'staff')->put($this->types.'/'.$deluxe->id, ['name' => 'Deluxe Room'])->assertSessionHasNoErrors();
    $this->actingAs($this->staff, 'staff')->put($this->types.'/'.$deluxe->id, ['form' => 'type-'.$deluxe->id, 'name' => 'Suite'])
        ->assertSessionHasErrorsIn('type-'.$deluxe->id, ['name' => 'Tipe kamar dengan nama itu sudah ada di hotel ini.']);

    expect($deluxe->fresh()?->name)->toBe('Deluxe Room');

    // Galat dan isian yang salah tampil di baris tipe itu. Sesi tidak diperiksa di antara kedua request: memeriksanya
    // memuat ulang galat dari sesi, dan di tes (sesi array, serialisasi JSON) galat itu lalu hilang di request berikutnya.
    $this->actingAs($this->staff, 'staff')->put($this->types.'/'.$deluxe->id, ['form' => 'type-'.$deluxe->id, 'name' => 'Suite']);
    $this->actingAs($this->staff, 'staff')->get($this->types)
        ->assertSee('id="type-'.$deluxe->id.'-error"', false)
        ->assertSee('value="Suite"', false);
});

it('memindahkan urutan tipe kamar naik dan turun', function (): void {
    // Nomor lama yang sama dan berlubang ikut dirapikan.
    $a = roomTypeFor($this->hotel, 'A', 0);
    $b = roomTypeFor($this->hotel, 'B', 0);
    $c = roomTypeFor($this->hotel, 'C', 7);
    $foreign = roomTypeFor($this->other, 'Z', 1);

    $this->actingAs($this->staff, 'staff')->post($this->types.'/'.$b->id.'/move', ['direction' => 'up'])->assertRedirect($this->types);
    expect(typeOrder($this->hotel))->toBe(['B', 'A', 'C'])
        ->and(RoomType::query()->where('hotel_id', $this->hotel->id)->orderBy('sort_order')->pluck('sort_order')->all())->toBe([1, 2, 3])
        ->and($foreign->fresh()?->sort_order)->toBe(1);

    $this->actingAs($this->staff, 'staff')->post($this->types.'/'.$a->id.'/move', ['direction' => 'down']);
    // Di ujung urutan tidak ada yang berubah, dan kembali tanpa galat.
    $this->actingAs($this->staff, 'staff')->post($this->types.'/'.$a->id.'/move', ['direction' => 'down'])->assertRedirect($this->types);
    $this->actingAs($this->staff, 'staff')->post($this->types.'/'.$b->id.'/move', ['direction' => 'up'])->assertRedirect($this->types);
    expect(typeOrder($this->hotel))->toBe(['B', 'C', 'A']);

    $this->actingAs($this->staff, 'staff')->post($this->types.'/'.$c->id.'/move', ['direction' => 'samping'])->assertSessionHasErrors('direction');
    expect(typeOrder($this->hotel))->toBe(['B', 'C', 'A']);
});

it('hanya menghapus tipe kamar yang tidak dipakai kamar mana pun', function (): void {
    $unused = roomTypeFor($this->hotel, 'Family', 1);
    $used = roomTypeFor($this->hotel, 'Deluxe', 2);
    $trashedOnly = roomTypeFor($this->hotel, 'Suite', 3);
    roomFor($this->hotel, ['room_type_id' => $used->id]);
    roomFor($this->hotel, ['room_type_id' => $trashedOnly->id])->delete();

    $this->actingAs($this->staff, 'staff')->delete($this->types.'/'.$unused->id)
        ->assertSessionHas('status', 'Tipe kamar "Family" dihapus.');
    $this->actingAs($this->staff, 'staff')->delete($this->types.'/'.$used->id)
        ->assertSessionHas('error', 'Tipe "Deluxe" masih dipakai kamar, termasuk kamar yang sudah dihapus, jadi tidak bisa dihapus.');
    $this->actingAs($this->staff, 'staff')->delete($this->types.'/'.$trashedOnly->id)->assertSessionHas('error');

    expect(typeOrder($this->hotel))->toBe(['Deluxe', 'Suite']);
});

it('hanya untuk tipe kamar hotel aktif, oleh staf yang punya hak kamar', function (): void {
    $foreign = roomTypeFor($this->other, 'Tipe Hotel Lain', 1);

    $this->actingAs($this->staff, 'staff')->put($this->types.'/'.$foreign->id, ['name' => 'Diambil'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->post($this->types.'/'.$foreign->id.'/move', ['direction' => 'up'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete($this->types.'/'.$foreign->id)->assertNotFound();
    expect($foreign->fresh()?->name)->toBe('Tipe Hotel Lain');

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get($this->types)->assertForbidden();
    $this->actingAs($plain, 'staff')->post($this->types, ['name' => 'Baru'])->assertForbidden();
});
