<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\AvailabilitySearch;
use App\Domain\Inventory\AvailabilityStatus;
use App\Domain\Inventory\CalendarNight;
use App\Domain\Inventory\RoomRate;
use App\Domain\Inventory\Stay;
use App\Domain\Inventory\UpdateRoomRates;
use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    // Hari ini 10 Desember 2026, supaya isi kalender bisa diperiksa pasti.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
    $this->hotel = Hotel::factory()->create(['code' => 'DM']);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin', 'sort_order' => 1]);
    $this->suite = roomFor($this->hotel, ['name' => 'Suite Keluarga', 'sort_order' => 2]);
    $this->foreignRoom = roomFor($this->other, ['name' => 'Kamar Hotel Lain']);

    Permission::findOrCreate('rooms.manage', 'staff');
    Role::findOrCreate('staf-kamar', 'staff')->syncPermissions(['rooms.manage']);
    $this->staff = Staff::factory()->create(['first_name' => 'Rina', 'last_name' => 'Resepsionis']);
    $this->staff->assignRole('staf-kamar');
    $this->staff->hotels()->attach($this->hotel);
    $this->rates = 'http://localhost/admin/rates';
});

function rateRow(Room $room, string $date, int $price, int $allotment): RoomRate
{
    return RoomRate::query()->create(['room_id' => $room->id, 'date' => $date, 'price' => $price, 'allotment' => $allotment]);
}

/**
 * Ringkasan malam di kalender: [harga, jatah, terjual, sisa, keadaan, lewat] per tanggal.
 *
 * @param  list<CalendarNight>  $nights
 * @return array<string, array{?int, ?int, int, int, string, bool}>
 */
function calendarNights(array $nights): array
{
    $summary = [];
    foreach ($nights as $night) {
        $summary[$night->date->toDateString()] = [$night->price, $night->allotment, $night->sold, $night->left(), $night->state()->value, $night->past];
    }

    return $summary;
}

it('menampilkan harga, jatah, terjual, dan sisa setiap malam dalam sebulan', function (): void {
    rateRow($this->room, '2026-12-05', 300_000, 3);
    rateRow($this->room, '2026-12-12', 300_000, 3);
    rateRow($this->room, '2026-12-13', 0, 2);
    rateRow($this->room, '2026-12-14', 350_000, 1);
    rateRow($this->room, '2026-12-15', 350_000, 1);
    bookNights($this->room, ['2026-12-14'], 1, BookingStatus::Pending);
    bookNights($this->room, ['2026-12-15'], 2, BookingStatus::Paid);
    // Booking yang kedaluwarsa tidak lagi memegang kamar.
    bookNights($this->room, ['2026-12-12'], 2, BookingStatus::Expired);

    $response = $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->room->id.'&month=2026-12')
        ->assertOk()
        ->assertSee('<title>Harga &amp; jatah — Panel Admin</title>', false)
        ->assertSee('Deluxe Twin, Desember 2026')
        ->assertSee('<option value="'.$this->suite->id.'" >Suite Keluarga</option>', false)
        ->assertDontSee('Kamar Hotel Lain')
        ->assertSee('href="'.e($this->rates.'?room='.$this->room->id.'&month=2026-11').'"', false)
        ->assertSee('href="'.e($this->rates.'?room='.$this->room->id.'&month=2027-01').'"', false)
        // Malam yang sudah lewat tidak bisa diubah; malam yang akan datang bisa.
        ->assertDontSee('date=2026-12-05')
        ->assertSee('href="'.e($this->rates.'?room='.$this->room->id.'&month=2026-12&date=2026-12-12').'#ubah"', false)
        ->assertSeeInOrder(['14', 'Habis', 'Rp350.000', 'Jatah 1', 'Terjual 1 · Sisa 0', '15', 'Terjual 2 · Sisa 0', 'Terjual melebihi jatah']);

    $nights = calendarNights($response->viewData('nights'));
    expect($nights)->toHaveCount(31)
        ->and($nights['2026-12-05'])->toBe([300_000, 3, 0, 3, 'open', true])
        // Malam ini masih bisa diubah.
        ->and($nights['2026-12-10'])->toBe([null, null, 0, 0, 'not_set', false])
        ->and($nights['2026-12-12'])->toBe([300_000, 3, 0, 3, 'open', false])
        ->and($nights['2026-12-13'])->toBe([0, 2, 0, 2, 'not_for_sale', false])
        ->and($nights['2026-12-14'])->toBe([350_000, 1, 1, 0, 'sold_out', false])
        ->and($nights['2026-12-15'])->toBe([350_000, 1, 2, 0, 'sold_out', false])
        ->and($nights['2026-12-16'])->toBe([null, null, 0, 0, 'not_set', false]);

    // Formulir satu malam terisi nilai sekarang; malam yang sudah lewat tidak dibuka.
    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->room->id.'&month=2026-12&date=2026-12-12')
        ->assertSee('Ubah malam Sabtu, 12 Desember 2026')
        ->assertSee('value="300000"', false);
    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->room->id.'&month=2026-12&date=2026-12-05')
        ->assertDontSee('Ubah malam');
});

it('mengubah harga dan jatah satu malam, lalu mencatat nilai lama dan barunya', function (): void {
    rateRow($this->room, '2026-12-12', 300_000, 3);
    $form = ['room' => $this->room->id, 'date' => '2026-12-12', 'price' => 'Rp350.000', 'allotment' => '4'];

    $this->actingAs($this->staff, 'staff')->post($this->rates, $form)
        ->assertRedirect($this->rates.'?room='.$this->room->id.'&month=2026-12')
        ->assertSessionHas('status', 'Diubah untuk 1 malam.');

    $rate = RoomRate::query()->where('room_id', $this->room->id)->sole();
    expect([$rate->price, $rate->allotment])->toBe([350_000, 4]);

    $entry = Activity::query()->inLog(UpdateRoomRates::LOG)->sole();
    expect($entry->causer?->is($this->staff))->toBeTrue()
        ->and($entry->subject?->is($this->room))->toBeTrue()
        ->and($entry->description)->toBe('Harga dan jatah diubah untuk 1 malam')
        ->and($entry->getProperty('changes'))->toBe([
            ['date' => '2026-12-12', 'from' => ['price' => 300_000, 'allotment' => 3], 'to' => ['price' => 350_000, 'allotment' => 4]],
        ]);

    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->room->id.'&month=2026-12')
        ->assertSeeInOrder(['Riwayat perubahan', 'Staf: Rina Resepsionis', 'Harga dan jatah diubah untuk 1 malam',
            'Harga Rp350.000', 'Jatah 4', '12 Des 2026:', 'Rp300.000, jatah 3', '→ Rp350.000, jatah 4']);

    // Riwayat hanya untuk kamar yang dipilih.
    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->suite->id.'&month=2026-12')
        ->assertSee('Belum ada perubahan yang dicatat untuk kamar ini.')
        ->assertDontSee('Harga dan jatah diubah');

    // Nilai yang sama tidak dicatat lagi.
    $this->actingAs($this->staff, 'staff')->post($this->rates, $form)
        ->assertSessionHas('status', 'Tidak ada yang berubah: nilai malam yang dipilih sudah sama.');
    expect(Activity::query()->inLog(UpdateRoomRates::LOG)->count())->toBe(1);

    // Formulir mengirim harga yang sudah terisi; ringkasannya hanya menyebut yang berubah.
    $this->actingAs($this->staff, 'staff')->post($this->rates, ['allotment' => '6'] + $form);
    expect(Activity::query()->inLog(UpdateRoomRates::LOG)->latest('id')->first()?->description)->toBe('Jatah diubah untuk 1 malam');

    // Malam tanpa tarif dibuat; jatah yang dikosongkan diisi 0.
    $this->actingAs($this->staff, 'staff')->post($this->rates, ['room' => $this->room->id, 'date' => '2026-12-20', 'price' => '400000', 'allotment' => '']);
    $created = RoomRate::query()->where('room_id', $this->room->id)->whereDate('date', '2026-12-20')->sole();
    expect([$created->price, $created->allotment])->toBe([400_000, 0]);
});

it('mengubah banyak malam menurut rentang dan hari, tanpa menyentuh isian yang dikosongkan', function (): void {
    rateRow($this->room, '2026-12-18', 300_000, 3);
    rateRow($this->room, '2026-12-21', 300_000, 3);

    // Jumat dan Sabtu, 14 sampai 27 Desember: 18, 19, 25, dan 26 Desember.
    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['room' => $this->room->id, 'from' => '2026-12-14', 'to' => '2026-12-27', 'days' => ['5', '6'], 'price' => '450000'])
        ->assertRedirect($this->rates.'?room='.$this->room->id.'&month=2026-12')
        ->assertSessionHas('status', 'Diubah untuk 4 malam.')
        // Belum ada yang terjual, jadi tidak ada peringatan walau jatah malam baru 0.
        ->assertSessionMissing('warning');

    $rates = RoomRate::query()->where('room_id', $this->room->id)->orderBy('date')->get()
        ->mapWithKeys(fn (RoomRate $rate): array => [$rate->date->toDateString() => [$rate->price, $rate->allotment]])->all();
    expect($rates)->toBe([
        '2026-12-18' => [450_000, 3],
        '2026-12-19' => [450_000, 0],
        '2026-12-21' => [300_000, 3],
        '2026-12-25' => [450_000, 0],
        '2026-12-26' => [450_000, 0],
    ]);

    $entry = Activity::query()->inLog(UpdateRoomRates::LOG)->sole();
    expect($entry->getProperty('range'))->toBe(['from' => '2026-12-14', 'to' => '2026-12-27'])
        ->and($entry->getProperty('weekdays'))->toBe([5, 6])
        ->and($entry->getProperty('changes'))->toHaveCount(4);

    // Jatah saja, untuk semua hari: harga yang sudah ada tetap.
    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['room' => $this->room->id, 'from' => '2026-12-18', 'to' => '2026-12-19', 'days' => range(1, 7), 'allotment' => '5'])
        ->assertSessionHas('status', 'Diubah untuk 2 malam.');
    expect(RoomRate::query()->where('room_id', $this->room->id)->whereDate('date', '2026-12-18')->sole()->only(['price', 'allotment']))
        ->toBe(['price' => 450_000, 'allotment' => 5]);

    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['room' => $this->room->id, 'from' => '2026-12-18', 'to' => '2026-12-20', 'days' => range(1, 7), 'allotment' => '5'])
        ->assertSessionHas('status', 'Diubah untuk 1 malam; 2 malam lain sudah bernilai sama.');

    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->room->id.'&month=2026-12')
        ->assertSee('14 Des 2026 – 27 Des 2026')
        ->assertSee('(Jum, Sab)');
});

it('menolak isian yang tidak sah', function (): void {
    $night = fn (array $input) => $this->actingAs($this->staff, 'staff')->post($this->rates, ['room' => $this->room->id] + $input);
    $bulk = fn (array $input) => $this->actingAs($this->staff, 'staff')->post($this->rates.'/bulk', ['room' => $this->room->id] + $input);

    $night(['date' => '2026-12-09', 'price' => '300000'])->assertSessionHasErrors(['date' => 'Malam yang sudah lewat tidak bisa diubah.']);
    $night(['date' => '2026-12-12'])->assertSessionHasErrors(['price' => 'Isi harga, jatah, atau keduanya.']);
    $night(['date' => '2026-12-12', 'price' => '-5'])->assertSessionHasErrors(['price' => 'Harga paling kecil 0.']);
    $night(['date' => '2026-12-12', 'allotment' => '1000'])->assertSessionHasErrors(['allotment' => 'Jatah paling besar 999.']);

    $bulk(['from' => '2026-12-09', 'to' => '2026-12-12', 'days' => [1], 'price' => '1'])
        ->assertSessionHasErrorsIn('bulk', ['from' => 'Malam yang sudah lewat tidak bisa diubah.']);
    $bulk(['from' => '2026-12-12', 'to' => '2026-12-11', 'days' => [1], 'price' => '1'])->assertSessionHasErrorsIn('bulk', 'to');
    // 12 Desember 2026 sampai 12 Desember 2027 tepat 366 malam; sehari lagi sudah melewati batas.
    $bulk(['from' => '2026-12-12', 'to' => '2027-12-13', 'days' => [1], 'price' => '1'])
        ->assertSessionHasErrorsIn('bulk', ['to' => 'Rentang paling panjang 366 malam.']);
    $bulk(['from' => '2026-12-12', 'to' => '2026-12-20', 'price' => '1'])->assertSessionHasErrorsIn('bulk', ['days' => 'Pilih paling sedikit satu hari.']);
    // 14 dan 15 Desember jatuh pada Senin dan Selasa.
    $bulk(['from' => '2026-12-14', 'to' => '2026-12-15', 'days' => [7], 'price' => '1'])
        ->assertSessionHasErrorsIn('bulk', ['days' => 'Tidak ada malam di rentang itu yang jatuh pada hari yang dipilih.']);

    expect(RoomRate::query()->count())->toBe(0)
        ->and(Activity::query()->inLog(UpdateRoomRates::LOG)->count())->toBe(0);

    // Tepat 366 malam masih boleh: Senin saja, 52 malam.
    $bulk(['from' => '2026-12-12', 'to' => '2027-12-12', 'days' => [1], 'price' => '1'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Diubah untuk 52 malam.');
});

it('menjaga aturannya juga bila layanan dipanggil langsung', function (): void {
    $rates = app(UpdateRoomRates::class);
    $night = CarbonImmutable::parse('2026-12-12');
    $tooMany = array_map(fn (int $i): CarbonImmutable => $night->addDays($i), range(0, UpdateRoomRates::MAX_NIGHTS));

    expect(fn () => $rates->apply($this->room, [CarbonImmutable::parse('2026-12-09'), $night], 1, null, $this->staff))
        ->toThrow(InvalidArgumentException::class, 'Malam yang sudah lewat tidak bisa diubah.')
        ->and(fn () => $rates->apply($this->room, [$night], null, null, $this->staff))->toThrow(InvalidArgumentException::class, 'Isi harga, jatah, atau keduanya.')
        ->and(fn () => $rates->apply($this->room, [], 1, null, $this->staff))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $rates->apply($this->room, $tooMany, 1, null, $this->staff))->toThrow(InvalidArgumentException::class)
        ->and(RoomRate::query()->count())->toBe(0);

    // Pelakunya staf yang diberikan, walau tidak ada yang sedang masuk.
    $result = $rates->apply($this->room, [$night, $night], 250_000, null, $this->staff);
    expect([$result->changed, $result->unchanged, $result->belowSold])->toBe([1, 0, 0])
        ->and(Activity::query()->inLog(UpdateRoomRates::LOG)->sole()->causer?->is($this->staff))->toBeTrue();
});

it('memperingatkan bila jatah menjadi lebih kecil dari kamar yang sudah terjual', function (): void {
    rateRow($this->room, '2026-12-20', 300_000, 3);
    bookNights($this->room, ['2026-12-20'], 2, BookingStatus::Paid);

    // Mengubah harga saja tidak menyentuh jatah 3, jadi tidak ada peringatan.
    $this->actingAs($this->staff, 'staff')->post($this->rates, ['room' => $this->room->id, 'date' => '2026-12-20', 'price' => '320000'])
        ->assertSessionHas('status', 'Diubah untuk 1 malam.')
        ->assertSessionMissing('warning');

    $this->actingAs($this->staff, 'staff')->post($this->rates, ['room' => $this->room->id, 'date' => '2026-12-20', 'allotment' => '1'])
        ->assertSessionHas('status', 'Diubah untuk 1 malam.')
        ->assertSessionHas('warning', 'Pada 1 malam, jatah lebih kecil dari kamar yang sudah terjual. Booking yang ada tetap berlaku, dan sisanya 0.');

    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->room->id.'&month=2026-12')
        ->assertSee('Pada 1 malam, jatah lebih kecil dari kamar yang sudah terjual.')
        ->assertSee('Terjual melebihi jatah');
});

it('langsung dipakai pencarian kamar', function (): void {
    $stay = new Stay(CarbonImmutable::parse('2026-12-20'), 2, 1, 2);
    expect(app(AvailabilitySearch::class)->forRoom($this->room, $stay)->status)->toBe(AvailabilityStatus::RateNotSet);

    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['room' => $this->room->id, 'from' => '2026-12-20', 'to' => '2026-12-21', 'days' => range(1, 7), 'price' => '325000', 'allotment' => '2']);

    $result = app(AvailabilitySearch::class)->forRoom($this->room, $stay);
    expect($result->status)->toBe(AvailabilityStatus::Available)
        ->and($result->roomSubtotal())->toBe(650_000);
});

it('hanya mengubah kamar hotel aktif, oleh staf yang punya hak kamar', function (): void {
    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->foreignRoom->id)
        ->assertOk()
        ->assertViewHas('room', fn (Room $room): bool => $room->is($this->room))
        ->assertDontSee('Kamar Hotel Lain');
    $this->actingAs($this->staff, 'staff')->post($this->rates, ['room' => $this->foreignRoom->id, 'date' => '2026-12-12', 'price' => '1'])->assertNotFound();
    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['room' => $this->foreignRoom->id, 'from' => '2026-12-12', 'to' => '2026-12-12', 'days' => [6], 'price' => '1'])
        ->assertNotFound();
    expect(RoomRate::query()->count())->toBe(0);

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get($this->rates)->assertForbidden();
    $this->actingAs($plain, 'staff')->get('http://localhost/admin')->assertDontSee('Harga &amp; jatah', false);

    $admin = Staff::factory()->superAdmin()->create();
    $this->actingAs($admin, 'staff')->get('http://localhost/admin')->assertSee('Harga &amp; jatah', false);
});

it('membuka kamar aktif pertama bila belum ada kamar yang dipilih', function (): void {
    $closed = roomFor($this->hotel, ['name' => 'Kamar Lama', 'sort_order' => 0, 'is_active' => false]);

    $this->actingAs($this->staff, 'staff')->get($this->rates)
        ->assertViewHas('room', fn (Room $room): bool => $room->is($this->room))
        ->assertSee('<option value="'.$closed->id.'" >Kamar Lama (nonaktif)</option>', false);
    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$closed->id)
        ->assertViewHas('room', fn (Room $room): bool => $room->is($closed));
});

it('memberi tahu bila hotel aktif belum punya kamar', function (): void {
    $empty = Hotel::factory()->create(['code' => 'KSG']);
    $staff = Staff::factory()->create();
    $staff->assignRole('staf-kamar');
    $staff->hotels()->attach($empty);

    $this->actingAs($staff, 'staff')->get($this->rates)->assertOk()->assertSee('Hotel ini belum punya kamar.');
});
