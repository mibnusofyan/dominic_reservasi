<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Promotion\Discounts;
use App\Domain\Promotion\LoyaltyTier;
use App\Domain\Staff\Staff;
use App\Http\Admin\Controllers\LoyaltyTierController;
use Carbon\CarbonImmutable;
use Database\Seeders\LoyaltyTierSeeder;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $this->room = roomFor($this->hotel);
    $this->admin = Staff::factory()->superAdmin()->create();

    // Staf hotel dengan hak kode promo tetap tidak boleh mengubah aturan yang berlaku untuk seluruh grup.
    Permission::findOrCreate('promo-codes.manage', 'staff');
    $this->staff = Staff::factory()->create();
    $this->staff->givePermissionTo('promo-codes.manage');
    $this->staff->hotels()->attach($this->hotel);
});

/**
 * Tingkat diskon tamu berulang.
 */
function loyaltyTier(int $stays, int $percent, bool $active = true, ?int $max = null): LoyaltyTier
{
    return LoyaltyTier::query()->create(['min_paid_stays' => $stays, 'discount_percent' => $percent, 'max_discount' => $max, 'is_active' => $active]);
}

it('menampilkan tingkat diskon dengan jumlah member yang sudah mencapainya', function (): void {
    $three = loyaltyTier(3, 5);
    $six = loyaltyTier(6, 8, false, 200_000);
    pastPaidStays(Member::factory()->create(), $this->room, 3);
    pastPaidStays(Member::factory()->create(), $this->room, 6);
    // Belum terhitung: booking yang menunggu bayar, dan menginap lunas yang check-out-nya hari ini.
    $almost = Member::factory()->create();
    pastPaidStays($almost, $this->room, 2);
    bookNights($this->room, [today()->subDays(5)->toDateString()], 1, BookingStatus::Pending, member: $almost);
    bookNights($this->room, [today()->subDay()->toDateString()], 1, BookingStatus::Paid, member: $almost);

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/loyalty-tiers')
        ->assertOk()
        ->assertSee('<title>Diskon tamu berulang — Panel Admin</title>', false)
        ->assertSeeInOrder(['Setelah 3 kali menginap', '2 member sudah mencapai tingkat ini.', 'Setelah 6 kali menginap', '1 member sudah mencapai tingkat ini.', 'Nonaktif'])
        ->assertSee('id="tier-'.$six->id.'-max_discount" name="max_discount" type="text" inputmode="numeric" class="admin-input mt-1"', false)
        ->assertSee('value="200000"', false)
        ->assertDontSee('Belum ada tingkat yang aktif')
        ->getContent();

    $threeCard = Str::between($html, 'Setelah 3 kali menginap', 'Ya, hapus tingkat 3 kali menginap');
    $sixCard = Str::between($html, 'Setelah 6 kali menginap', 'Ya, hapus tingkat 6 kali menginap');
    expect($threeCard)->not->toContain('Nonaktif')->toContain('name="is_active" value="1" checked')
        ->and($sixCard)->toContain('Nonaktif')->toContain('name="is_active" value="1" >');

    // Tanpa tingkat yang aktif, tamu belum mendapat diskon.
    $three->update(['is_active' => false]);
    $this->actingAs($this->admin, 'staff')->get('/admin/loyalty-tiers')
        ->assertSee('Belum ada tingkat yang aktif, jadi tamu belum mendapat diskon tamu berulang.');
});

it('menambahkan tingkat dan menolak isian yang tidak sah', function (): void {
    loyaltyTier(3, 5);

    $this->actingAs($this->admin, 'staff')->post('/admin/loyalty-tiers', [
        'form' => 'create', 'min_paid_stays' => '6', 'discount_percent' => '8', 'max_discount' => 'Rp200.000', 'is_active' => '1',
    ])->assertRedirect(route('admin.loyalty-tiers.index'))
        ->assertSessionHas('status', 'Tingkat diskon setelah 6 kali menginap ditambahkan.');
    expect(LoyaltyTier::query()->where('min_paid_stays', 6)->sole()->only(['discount_percent', 'max_discount', 'is_active']))
        ->toBe(['discount_percent' => 8, 'max_discount' => 200_000, 'is_active' => true]);

    $this->actingAs($this->admin, 'staff')->post('/admin/loyalty-tiers', ['form' => 'create', 'min_paid_stays' => '10', 'discount_percent' => '10'])
        ->assertSessionHasNoErrors();
    expect(LoyaltyTier::query()->where('min_paid_stays', 10)->sole()->only(['max_discount', 'is_active']))
        ->toBe(['max_discount' => null, 'is_active' => false]);

    foreach ([
        [['min_paid_stays' => '3'], 'min_paid_stays', 'Sudah ada tingkat untuk jumlah menginap itu.'],
        [['min_paid_stays' => ''], 'min_paid_stays', 'Jumlah menginap wajib diisi.'],
        [['min_paid_stays' => '0'], 'min_paid_stays', 'Jumlah menginap harus antara 1 dan 1.000.'],
        [['min_paid_stays' => '1001'], 'min_paid_stays', 'Jumlah menginap harus antara 1 dan 1.000.'],
        [['discount_percent' => '0'], 'discount_percent', 'Potongan harus antara 1 dan 99 persen.'],
        [['discount_percent' => '100'], 'discount_percent', 'Potongan harus antara 1 dan 99 persen.'],
        [['max_discount' => '0'], 'max_discount', 'Batas potongan harus antara Rp1 dan Rp100.000.000.'],
    ] as [$overrides, $field, $message]) {
        $this->actingAs($this->admin, 'staff')->post('/admin/loyalty-tiers', $overrides + ['form' => 'create', 'min_paid_stays' => '20', 'discount_percent' => '10'])
            ->assertSessionHasErrorsIn('create', [$field => $message]);
    }

    expect(LoyaltyTier::query()->count())->toBe(3);
});

it('menampilkan galat tambah tingkat di formulirnya saja', function (): void {
    $three = loyaltyTier(3, 5);

    $this->actingAs($this->admin, 'staff')->from('/admin/loyalty-tiers')
        ->post('/admin/loyalty-tiers', ['form' => 'create', 'min_paid_stays' => '3', 'discount_percent' => '7', 'is_active' => '1'])
        ->assertRedirect('/admin/loyalty-tiers');

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/loyalty-tiers')
        ->assertSee('<p id="new-min_paid_stays-error" class="mt-1 text-sm text-red-700">Sudah ada tingkat untuk jumlah menginap itu.</p>', false)
        ->assertSee('aria-invalid="true" aria-describedby="new-min_paid_stays-error"', false)
        ->assertDontSee('id="tier-'.$three->id.'-min_paid_stays-error"', false)
        ->getContent();
    $createCard = Str::after($html, 'Tambah tingkat');
    expect($createCard)->toContain('value="7"')->toContain('name="is_active" value="1" checked');
});

it('mengubah tingkat dengan galat per tingkat, dan perubahannya langsung dipakai checkout', function (): void {
    $three = loyaltyTier(3, 5);
    $six = loyaltyTier(6, 8);
    $member = Member::factory()->create();
    pastPaidStays($member, $this->room, 3);
    $discounts = app(Discounts::class);
    expect($discounts->loyalty($member, 1_000_000)->amount)->toBe(50_000);

    // Galatnya hanya tampil di formulir tingkat yang dikirim.
    $this->actingAs($this->admin, 'staff')->from('/admin/loyalty-tiers')
        ->put('/admin/loyalty-tiers/'.$six->id, ['form' => 'tier-'.$six->id, 'min_paid_stays' => '3', 'discount_percent' => '9', 'is_active' => '1'])
        ->assertRedirect('/admin/loyalty-tiers');
    $html = $this->actingAs($this->admin, 'staff')->get('/admin/loyalty-tiers')
        ->assertSee('<p id="tier-'.$six->id.'-min_paid_stays-error" class="mt-1 text-sm text-red-700">Sudah ada tingkat untuk jumlah menginap itu.</p>', false)
        ->assertDontSee('id="tier-'.$three->id.'-min_paid_stays-error"', false)
        ->assertDontSee('id="new-min_paid_stays-error"', false)
        ->getContent();
    expect(Str::between($html, 'Setelah 6 kali menginap', 'Ya, hapus tingkat 6 kali menginap'))->toContain('value="9"')->toContain('value="3"')
        ->and(Str::between($html, 'Setelah 3 kali menginap', 'Ya, hapus tingkat 3 kali menginap'))->toContain('value="5"')->not->toContain('value="9"');
    expect($six->fresh()?->min_paid_stays)->toBe(6);

    $this->actingAs($this->admin, 'staff')->put('/admin/loyalty-tiers/'.$three->id, [
        'form' => 'tier-'.$three->id, 'min_paid_stays' => '3', 'discount_percent' => '10', 'max_discount' => '60.000', 'is_active' => '1',
    ])->assertRedirect(route('admin.loyalty-tiers.index'))->assertSessionHas('status', 'Tingkat diskon disimpan.');
    expect($discounts->loyalty($member, 1_000_000)->amount)->toBe(60_000);

    // Dinonaktifkan: member tidak lagi mendapat potongan.
    $this->actingAs($this->admin, 'staff')->put('/admin/loyalty-tiers/'.$three->id, ['form' => 'tier-'.$three->id, 'min_paid_stays' => '3', 'discount_percent' => '10'])
        ->assertSessionHasNoErrors();
    expect($three->fresh()?->only(['discount_percent', 'max_discount', 'is_active']))->toBe(['discount_percent' => 10, 'max_discount' => null, 'is_active' => false])
        ->and($discounts->loyalty($member, 1_000_000)->amount)->toBe(0);
});

it('menghapus tingkat', function (): void {
    $tier = loyaltyTier(3, 5);
    loyaltyTier(6, 8);

    $this->actingAs($this->admin, 'staff')->delete('/admin/loyalty-tiers/'.$tier->id)
        ->assertRedirect(route('admin.loyalty-tiers.index'))
        ->assertSessionHas('status', 'Tingkat diskon setelah 3 kali menginap dihapus.');

    expect(LoyaltyTier::query()->pluck('min_paid_stays')->all())->toBe([6]);
});

it('hanya untuk super admin', function (): void {
    $tier = loyaltyTier(3, 5);
    $menu = 'href="'.route('admin.loyalty-tiers.index').'"';

    $this->actingAs($this->staff, 'staff')->get('/admin/loyalty-tiers')->assertForbidden();
    $this->actingAs($this->staff, 'staff')->post('/admin/loyalty-tiers', ['form' => 'create', 'min_paid_stays' => '6', 'discount_percent' => '8'])->assertForbidden();
    $this->actingAs($this->staff, 'staff')->put('/admin/loyalty-tiers/'.$tier->id, ['form' => 'tier-'.$tier->id, 'min_paid_stays' => '3', 'discount_percent' => '50', 'is_active' => '1'])->assertForbidden();
    $this->actingAs($this->staff, 'staff')->delete('/admin/loyalty-tiers/'.$tier->id)->assertForbidden();
    $this->actingAs($this->staff, 'staff')->get('/admin')->assertOk()->assertDontSee($menu, false)->assertSee('href="'.route('admin.promo-codes.index').'"', false);
    $this->actingAs($this->admin, 'staff')->get('/admin')->assertOk()->assertSee($menu, false);

    expect(LoyaltyTier::query()->sole()->only(['min_paid_stays', 'discount_percent']))->toBe(['min_paid_stays' => 3, 'discount_percent' => 5]);
});

it('membuat tingkat sementara dalam keadaan nonaktif di luar lokal', function (): void {
    $this->seed(LoyaltyTierSeeder::class);
    expect(LoyaltyTier::query()->sole()->only(['min_paid_stays', 'discount_percent', 'max_discount', 'is_active']))
        ->toBe(['min_paid_stays' => 3, 'discount_percent' => 5, 'max_discount' => null, 'is_active' => false]);

    // Di lokal aktif, supaya mudah dicoba; tingkat yang sudah ada tidak ditimpa.
    $this->app['env'] = 'local';
    $this->seed(LoyaltyTierSeeder::class);
    expect(LoyaltyTier::query()->sole()->is_active)->toBeFalse();
    LoyaltyTier::query()->delete();
    $this->seed(LoyaltyTierSeeder::class);
    expect(LoyaltyTier::query()->sole()->is_active)->toBeTrue();
});

it('mencatat penambahan, perubahan, dan penghapusan tingkat diskon di jejaknya', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:15'));
    $this->actingAs($this->admin, 'staff')->post('/admin/loyalty-tiers', [
        'form' => 'create', 'min_paid_stays' => '6', 'discount_percent' => '8', 'max_discount' => 'Rp200.000', 'is_active' => '1',
    ])->assertSessionHasNoErrors();
    $tier = LoyaltyTier::query()->sole();
    $changed = ['form' => 'tier-'.$tier->id, 'min_paid_stays' => '7', 'discount_percent' => '10', 'max_discount' => ''];

    $this->actingAs($this->admin, 'staff')->put('/admin/loyalty-tiers/'.$tier->id, $changed)->assertSessionHasNoErrors();
    $this->actingAs($this->admin, 'staff')->put('/admin/loyalty-tiers/'.$tier->id, $changed)->assertSessionHasNoErrors();
    // Tingkat yang ditambahkan tanpa dicentang aktif tercatat nonaktif.
    $this->actingAs($this->admin, 'staff')->post('/admin/loyalty-tiers', [
        'form' => 'create', 'min_paid_stays' => '3', 'discount_percent' => '5', 'max_discount' => '',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin, 'staff')->delete('/admin/loyalty-tiers/'.$tier->id)->assertRedirect(route('admin.loyalty-tiers.index'));

    $entries = Activity::query()->inLog(LoyaltyTierController::LOG)->orderBy('id')->get()
        ->map(fn (Activity $entry): array => [$entry->event, $entry->description, $entry->getProperty('label'), $entry->getProperty('changes'), $entry->causer_id])
        ->all();
    expect($entries)->toBe([
        ['created', 'Tingkat diskon ditambahkan', 'Setelah 6 kali menginap', ['Potongan: 8%', 'Batas potongan: Rp200.000', 'Aktif'], $this->admin->id],
        ['updated', 'Tingkat diskon diubah', 'Setelah 7 kali menginap', [
            'Setelah: 6 kali menginap → 7 kali menginap', 'Potongan: 8% → 10%', 'Batas potongan: Rp200.000 → Tanpa batas', 'Dinonaktifkan',
        ], $this->admin->id],
        ['created', 'Tingkat diskon ditambahkan', 'Setelah 3 kali menginap', ['Potongan: 5%', 'Batas potongan: Tanpa batas', 'Nonaktif'], $this->admin->id],
        ['deleted', 'Tingkat diskon dihapus', 'Setelah 7 kali menginap', null, $this->admin->id],
    ]);

    // Halaman memuat catatan semua tingkat, jadi setiap catatan menyebut tingkatnya, dengan waktu dan pelakunya.
    $this->actingAs($this->admin, 'staff')->get('/admin/loyalty-tiers')->assertOk()
        ->assertSeeInOrder(['Riwayat perubahan', 'Tingkat diskon dihapus: Setelah 7 kali menginap', '10 Desember 2026, 09:15', $this->admin->fullName(),
            'Tingkat diskon ditambahkan: Setelah 3 kali menginap', 'Tingkat diskon diubah: Setelah 7 kali menginap', 'Potongan: 8% → 10%',
            'Tingkat diskon ditambahkan: Setelah 6 kali menginap']);
});
