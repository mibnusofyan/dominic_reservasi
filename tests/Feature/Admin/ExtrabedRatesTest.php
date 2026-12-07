<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Inventory\ExtrabedRateSheet;
use App\Domain\Inventory\ExtrabedStock;
use App\Domain\Inventory\RoomRate;
use App\Domain\Inventory\RoomRateSheet;
use App\Domain\Inventory\Stay;
use App\Domain\Staff\Staff;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    // Hari ini 10 Desember 2026, hari Kamis.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
    $this->hotel = Hotel::factory()->create(['code' => 'DM', 'extrabed_default_price' => 200_000, 'extrabed_default_allotment' => 10]);
    $this->other = Hotel::factory()->create(['code' => 'DUA']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin']);
    $this->otherRoom = roomFor($this->other, ['name' => 'Kamar Hotel Lain']);

    Permission::findOrCreate('rooms.manage', 'staff');
    Role::findOrCreate('staf-kamar', 'staff')->syncPermissions(['rooms.manage']);
    $this->staff = Staff::factory()->create(['first_name' => 'Rina', 'last_name' => 'Resepsionis']);
    $this->staff->assignRole('staf-kamar');
    $this->staff->hotels()->attach($this->hotel);
    $this->rates = 'http://localhost/admin/rates';
    $this->extrabeds = 'http://localhost/admin/rates?sheet=extrabed&month=2026-12';
});

function extrabedRow(Hotel $hotel, string $date, int $price, int $allotment): ExtrabedRate
{
    return ExtrabedRate::query()->create(['hotel_id' => $hotel->id, 'date' => $date, 'price' => $price, 'allotment' => $allotment]);
}

it('menampilkan harga, jatah, terjual, dan sisa extrabed hotel aktif setiap malam', function (): void {
    extrabedRow($this->hotel, '2026-12-12', 150_000, 3);
    extrabedRow($this->hotel, '2026-12-13', 150_000, 3);
    extrabedRow($this->hotel, '2026-12-14', 0, 2);
    extrabedRow($this->other, '2026-12-12', 900_000, 9);
    // Dua extrabed untuk 12–13 Desember dan satu lagi untuk 13 Desember.
    bookNights($this->room, ['2026-12-12', '2026-12-13'], 1, BookingStatus::Pending, extrabeds: 2);
    bookNights($this->room, ['2026-12-13'], 1, BookingStatus::Paid, extrabeds: 1);
    // Booking kedaluwarsa dan booking hotel lain tidak dihitung.
    bookNights($this->room, ['2026-12-12'], 1, BookingStatus::Expired, extrabeds: 3);
    bookNights($this->otherRoom, ['2026-12-12'], 1, BookingStatus::Paid, extrabeds: 4);

    $response = $this->actingAs($this->staff, 'staff')->get($this->extrabeds)
        ->assertOk()
        ->assertSee('Extrabed, Desember 2026')
        ->assertDontSee('id="room"', false)
        ->assertSee('Jatah (extrabed)')
        ->assertSee('Bawaan hotel dari sistem lama: harga Rp200.000,')
        ->assertSee('jatah 10. Bawaan ini tidak dipakai otomatis')
        ->assertSee('Belum ada perubahan yang dicatat untuk extrabed hotel ini.')
        ->assertSee('href="'.e($this->rates.'?sheet=extrabed&month=2027-01').'"', false);

    // Tab Extrabed yang aktif; tab Kamar menautkan ke kamar bawaan untuk bulan yang sama.
    $tab = fn (string $url): string => '/<a href="'.preg_quote(e($url), '/').'"[^>]*>/';
    $html = (string) $response->getContent();
    preg_match($tab($this->extrabeds), $html, $extrabedTab);
    preg_match($tab($this->rates.'?month=2026-12'), $html, $roomTab);
    expect($extrabedTab[0] ?? '')->toContain('aria-current="page"')
        ->and($roomTab[0] ?? null)->not->toBeNull()
        ->and($roomTab[0] ?? '')->not->toContain('aria-current');

    $nights = calendarNights($response->viewData('nights'));
    expect($nights)->toHaveCount(31)
        ->and($nights['2026-12-12'])->toBe([150_000, 3, 2, 1, 'open', false])
        ->and($nights['2026-12-13'])->toBe([150_000, 3, 3, 0, 'sold_out', false])
        ->and($nights['2026-12-14'])->toBe([0, 2, 0, 2, 'not_for_sale', false])
        ->and($nights['2026-12-15'])->toBe([null, null, 0, 0, 'not_set', false]);

    // Halaman kamar menautkan ke extrabed untuk bulan yang sama.
    $roomPage = (string) $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->room->id.'&month=2026-12')
        ->assertDontSee('Bawaan hotel dari sistem lama')
        ->getContent();
    preg_match($tab($this->extrabeds), $roomPage, $extrabedLink);
    expect($extrabedLink[0] ?? null)->not->toBeNull()
        ->and($extrabedLink[0] ?? '')->not->toContain('aria-current');
});

it('mengubah extrabed satu malam dan banyak malam, dengan riwayat milik hotel', function (): void {
    extrabedRow($this->hotel, '2026-12-12', 150_000, 3);

    $this->actingAs($this->staff, 'staff')
        ->post($this->rates, ['sheet' => 'extrabed', 'date' => '2026-12-12', 'price' => 'Rp175.000', 'allotment' => '3'])
        ->assertRedirect($this->extrabeds)
        ->assertSessionHas('status', 'Diubah untuk 1 malam.');

    // Jumat dan Sabtu, 14 sampai 27 Desember.
    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['sheet' => 'extrabed', 'from' => '2026-12-14', 'to' => '2026-12-27', 'days' => ['5', '6'], 'price' => '200000', 'allotment' => '10'])
        ->assertRedirect($this->extrabeds)
        ->assertSessionHas('status', 'Diubah untuk 4 malam.');

    $rows = ExtrabedRate::query()->orderBy('date')->get()
        ->mapWithKeys(fn (ExtrabedRate $rate): array => [$rate->hotel_id.' '.$rate->date->toDateString() => [$rate->price, $rate->allotment]])->all();
    $hotel = $this->hotel->id;
    expect($rows)->toBe([
        "{$hotel} 2026-12-12" => [175_000, 3],
        "{$hotel} 2026-12-18" => [200_000, 10],
        "{$hotel} 2026-12-19" => [200_000, 10],
        "{$hotel} 2026-12-25" => [200_000, 10],
        "{$hotel} 2026-12-26" => [200_000, 10],
    ])
        ->and(RoomRate::query()->count())->toBe(0);

    $entries = Activity::query()->inLog(ExtrabedRateSheet::LOG)->with(['subject', 'causer'])->orderBy('id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->every(fn (Activity $entry): bool => $entry->subject?->is($this->hotel) === true && $entry->causer?->is($this->staff) === true))->toBeTrue()
        ->and($entries[0]->description)->toBe('Harga diubah untuk 1 malam')
        ->and($entries[0]->getProperty('changes'))->toBe([
            ['date' => '2026-12-12', 'from' => ['price' => 150_000, 'allotment' => 3], 'to' => ['price' => 175_000, 'allotment' => 3]],
        ])
        ->and($entries[1]->description)->toBe('Harga dan jatah diubah untuk 4 malam')
        ->and($entries[1]->getProperty('weekdays'))->toBe([5, 6])
        ->and(Activity::query()->inLog(RoomRateSheet::LOG)->count())->toBe(0);

    $this->actingAs($this->staff, 'staff')->get($this->extrabeds)
        ->assertSeeInOrder(['Riwayat perubahan', 'Staf: Rina Resepsionis', 'Harga dan jatah diubah untuk 4 malam', '(Jum, Sab)',
            'Harga diubah untuk 1 malam', '12 Des 2026:', 'Rp150.000, jatah 3', '→ Rp175.000, jatah 3']);

    // Riwayat kamar terpisah dari riwayat extrabed.
    $this->actingAs($this->staff, 'staff')->get($this->rates.'?room='.$this->room->id.'&month=2026-12')
        ->assertSee('Belum ada perubahan yang dicatat untuk kamar ini.');
});

it('menjadikan extrabed belum diatur lagi, termasuk malam yang tidak dijual', function (): void {
    extrabedRow($this->hotel, '2026-12-12', 150_000, 3);
    extrabedRow($this->hotel, '2026-12-13', 0, 0);
    extrabedRow($this->other, '2026-12-12', 900_000, 9);

    $this->actingAs($this->staff, 'staff')
        ->post($this->rates, ['sheet' => 'extrabed', 'date' => '2026-12-12', 'clear' => '1'])
        ->assertRedirect($this->extrabeds)
        ->assertSessionHas('status', 'Dijadikan belum diatur untuk 1 malam.');

    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['sheet' => 'extrabed', 'from' => '2026-12-13', 'to' => '2026-12-13', 'days' => range(1, 7), 'clear' => '1'])
        ->assertRedirect($this->extrabeds)
        ->assertSessionHas('status', 'Dijadikan belum diatur untuk 1 malam.');

    expect(ExtrabedRate::query()->where('hotel_id', $this->hotel->id)->count())->toBe(0)
        // Extrabed hotel lain tidak tersentuh.
        ->and(ExtrabedRate::query()->where('hotel_id', $this->other->id)->count())->toBe(1);

    $response = $this->actingAs($this->staff, 'staff')->get($this->extrabeds)
        ->assertSeeInOrder(['Riwayat perubahan',
            'Harga dan jatah dihapus untuk 1 malam', 'Rp0, jatah 0 → belum diatur (1 malam): 13 Des 2026',
            'Harga dan jatah dihapus untuk 1 malam', '12 Des 2026: Rp150.000, jatah 3 → belum diatur']);
    $nights = calendarNights($response->viewData('nights'));
    expect($nights['2026-12-12'][4])->toBe('not_set')
        ->and($nights['2026-12-13'][4])->toBe('not_set');
});

it('memakai aturan isian yang sama dengan kalender kamar', function (): void {
    $night = fn (array $input) => $this->actingAs($this->staff, 'staff')->post($this->rates, ['sheet' => 'extrabed'] + $input);

    $night(['date' => '2026-12-09', 'price' => '1'])->assertSessionHasErrors(['date' => 'Malam yang sudah lewat tidak bisa diubah.']);
    $night(['date' => '2026-12-12'])->assertSessionHasErrors(['price' => 'Isi harga, jatah, atau keduanya.']);
    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['sheet' => 'extrabed', 'from' => '2026-12-12', 'to' => '2026-12-20', 'price' => '1'])
        ->assertSessionHasErrorsIn('bulk', ['days' => 'Pilih paling sedikit satu hari.']);

    expect(ExtrabedRate::query()->count())->toBe(0);
});

it('memperingatkan bila jatah extrabed lebih kecil dari yang sudah terjual', function (): void {
    extrabedRow($this->hotel, '2026-12-20', 150_000, 3);
    bookNights($this->room, ['2026-12-20'], 1, BookingStatus::Paid, extrabeds: 2);

    $this->actingAs($this->staff, 'staff')->post($this->rates, ['sheet' => 'extrabed', 'date' => '2026-12-20', 'price' => '160000'])
        ->assertSessionMissing('warning');
    $this->actingAs($this->staff, 'staff')->post($this->rates, ['sheet' => 'extrabed', 'date' => '2026-12-20', 'allotment' => '1'])
        ->assertSessionHas('status', 'Diubah untuk 1 malam.')
        ->assertSessionHas('warning', 'Pada 1 malam, jatah lebih kecil dari extrabed yang sudah terjual. Booking yang ada tetap berlaku, dan sisanya 0.');

    $this->actingAs($this->staff, 'staff')->get($this->extrabeds)->assertSee('Terjual melebihi jatah');
});

it('langsung dipakai checkout', function (): void {
    $stay = new Stay(CarbonImmutable::parse('2026-12-20'), 2, 1, 2);
    $stock = app(ExtrabedStock::class);
    expect($stock->check($this->hotel->id, $stay, 1)->isAvailable())->toBeFalse();

    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['sheet' => 'extrabed', 'from' => '2026-12-20', 'to' => '2026-12-21', 'days' => range(1, 7), 'price' => '150000', 'allotment' => '2']);

    // Booking yang check-out pada 20 Desember dan yang check-in pada 22 Desember tidak memakai malam 20–21 Desember.
    bookNights($this->room, ['2026-12-19'], 1, BookingStatus::Paid, extrabeds: 2);
    bookNights($this->room, ['2026-12-22'], 1, BookingStatus::Paid, extrabeds: 2);

    $offer = $stock->check($this->hotel->id, $stay, 2);
    expect($offer->isAvailable())->toBeTrue()
        ->and($offer->unitsLeft)->toBe(2)
        ->and($offer->total())->toBe(600_000)
        ->and($stock->check($this->other->id, $stay, 1)->isAvailable())->toBeFalse();

    // Dua extrabed yang dipesan untuk 20 Desember menghabiskan malam itu.
    bookNights($this->room, ['2026-12-20'], 1, BookingStatus::Pending, extrabeds: 2);
    expect($stock->check($this->hotel->id, $stay, 1)->isAvailable())->toBeFalse();
});

it('hanya mengubah extrabed hotel aktif, oleh staf yang punya hak kamar', function (): void {
    extrabedRow($this->other, '2026-12-12', 900_000, 9);

    $this->actingAs($this->staff, 'staff')
        ->post($this->rates.'/bulk', ['sheet' => 'extrabed', 'from' => '2026-12-12', 'to' => '2026-12-12', 'days' => [6], 'price' => '1', 'allotment' => '1']);
    expect(ExtrabedRate::query()->where('hotel_id', $this->other->id)->sole()->only(['price', 'allotment']))->toBe(['price' => 900_000, 'allotment' => 9])
        ->and(ExtrabedRate::query()->where('hotel_id', $this->hotel->id)->count())->toBe(1);

    $plain = Staff::factory()->create();
    $plain->hotels()->attach($this->hotel);
    $this->actingAs($plain, 'staff')->get($this->extrabeds)->assertForbidden();
    $this->actingAs($plain, 'staff')->post($this->rates, ['sheet' => 'extrabed', 'date' => '2026-12-12', 'price' => '1'])->assertForbidden();
});

it('bisa mengatur extrabed walau hotel belum punya kamar', function (): void {
    $empty = Hotel::factory()->create(['code' => 'KSG']);
    $staff = Staff::factory()->create();
    $staff->assignRole('staf-kamar');
    $staff->hotels()->attach($empty);

    $this->actingAs($staff, 'staff')->get($this->rates)->assertOk()->assertSee('Hotel ini belum punya kamar.');
    $this->actingAs($staff, 'staff')->get($this->extrabeds)
        ->assertOk()
        ->assertSee('Extrabed, Desember 2026')
        ->assertDontSee('Bawaan hotel dari sistem lama');
    $this->actingAs($staff, 'staff')->post($this->rates, ['sheet' => 'extrabed', 'date' => '2026-12-12', 'price' => '100000', 'allotment' => '2'])
        ->assertSessionHas('status', 'Diubah untuk 1 malam.');
    expect(ExtrabedRate::query()->where('hotel_id', $empty->id)->count())->toBe(1);
});
