<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Promotion\Discounts;
use App\Domain\Promotion\PromoCode;
use App\Domain\Promotion\PromoDiscountType;
use App\Domain\Staff\Staff;
use App\Http\Admin\Controllers\PromoCodeController;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua', 'code' => 'DUA']);
    $this->room = roomFor($this->hotel);
    $this->otherRoom = roomFor($this->other, ['name' => 'Kamar Dua']);

    // Data impor tidak punya hak kode promo; permission ini baru dan diberikan lewat role.
    Permission::findOrCreate('promo-codes.manage', 'staff');
    Role::findOrCreate('staf-promo', 'staff')->syncPermissions(['promo-codes.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-promo');
    $this->staff->hotels()->attach($this->hotel);
});

/**
 * Isian formulir kode promo yang sah; isian tambahan menimpa bawaannya.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function promoForm(array $overrides = []): array
{
    return $overrides + [
        'code' => 'HEMAT20', 'description' => '', 'discount_type' => 'fixed', 'discount_value' => '20000', 'max_discount' => '',
        'min_spend' => '', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addMonth()->toDateString(), 'quota' => '',
        'per_member_limit' => '1', 'is_active' => '1',
    ];
}

it('menampilkan kode hotel aktif dan kode semua hotel dengan keadaan dan pemakaiannya', function (): void {
    $running = promoCode(['code' => 'BERJALAN', 'hotel_id' => $this->hotel->id, 'quota' => 2, 'description' => 'Promo akhir tahun']);
    usePromo(bookNights($this->room, [today()->addDays(10)->toDateString()], 1, BookingStatus::Paid), $running);
    // Booking yang kedaluwarsa tidak dihitung, seperti saat checkout.
    usePromo(bookNights($this->room, [today()->addDays(11)->toDateString()], 1, BookingStatus::Expired), $running);
    promoCode(['code' => 'NANTI', 'hotel_id' => $this->hotel->id, 'starts_on' => today()->addDay()->toDateString()]);
    promoCode(['code' => 'LEWAT', 'hotel_id' => $this->hotel->id, 'ends_on' => today()->subDay()->toDateString()]);
    promoCode(['code' => 'MATI', 'hotel_id' => $this->hotel->id, 'is_active' => false]);
    $full = promoCode(['code' => 'PENUH', 'quota' => 1, 'discount_type' => PromoDiscountType::Percent, 'discount_value' => 10, 'max_discount' => 100_000, 'min_spend' => 500_000]);
    // Kode semua hotel yang dipakai di hotel lain juga menghabiskan kuotanya.
    usePromo(bookNights($this->otherRoom, [today()->addDays(12)->toDateString()], 1, BookingStatus::Pending), $full);
    promoCode(['code' => 'HARIINI', 'hotel_id' => $this->hotel->id, 'starts_on' => today()->toDateString(), 'ends_on' => today()->toDateString()]);
    promoCode(['code' => 'HOTELDUA', 'hotel_id' => $this->other->id]);

    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes')
        ->assertOk()
        ->assertSee('<title>Kode promo — Panel Admin</title>', false)
        ->assertSee('Kode untuk semua hotel hanya bisa diubah super admin.')
        ->assertSeeInOrder(['HARIINI', 'Hotel ini', 'Berlaku',
            'PENUH', '10%, paling banyak Rp100.000', 'Minimal transaksi Rp500.000', 'Semua hotel', '1 / 1', 'Kuota habis',
            'MATI', 'Nonaktif', 'LEWAT', 'Berakhir', 'NANTI', 'Belum berlaku',
            'BERJALAN', 'Promo akhir tahun', 'Rp50.000', 'Hotel ini', '1 / 2', 'Berlaku'])
        ->assertSee('href="'.route('admin.promo-codes.edit', ['promoCode' => $running->id]).'"', false)
        ->assertDontSee('HOTELDUA');

    $this->actingAs(Staff::factory()->superAdmin()->create(), 'staff')->get('/admin/promo-codes')
        ->assertOk()
        ->assertDontSee('Kode untuk semua hotel hanya bisa diubah super admin.');
});

it('menambahkan kode untuk hotel aktif dengan isian yang dirapikan, dan kode itu langsung dipakai checkout', function (): void {
    $response = $this->actingAs($this->staff, 'staff')->post('/admin/promo-codes', promoForm([
        'code' => ' hemat 20 ', 'discount_value' => 'Rp20.000', 'max_discount' => '5.000', 'min_spend' => 'Rp 300.000',
        'quota' => '1.000', 'per_member_limit' => '2', 'description' => 'Promo staf',
        // Staf hotel tidak bisa memilih semua hotel.
        'scope' => 'all',
    ]));

    $code = PromoCode::query()->where('code', 'HEMAT20')->sole();
    $response->assertRedirect(route('admin.promo-codes.edit', ['promoCode' => $code->id]))
        ->assertSessionHas('status', 'Kode promo HEMAT20 ditambahkan.');
    expect($code->only(['hotel_id', 'description', 'discount_type', 'discount_value', 'max_discount', 'min_spend', 'quota', 'per_member_limit', 'is_active', 'created_by']))
        ->toBe([
            'hotel_id' => $this->hotel->id, 'description' => 'Promo staf', 'discount_type' => PromoDiscountType::Fixed, 'discount_value' => 20_000,
            // Batas potongan hanya untuk potongan persen.
            'max_discount' => null, 'min_spend' => 300_000, 'quota' => 1_000, 'per_member_limit' => 2, 'is_active' => true,
            'created_by' => $this->staff->id,
        ])
        ->and($code->starts_on->toDateString())->toBe(today()->toDateString())
        ->and($code->ends_on->toDateString())->toBe(today()->addMonth()->toDateString());

    $discounts = app(Discounts::class);
    expect($discounts->promo('hemat20', $this->hotel->id, null, 400_000)->amount)->toBe(20_000)
        ->and($discounts->promo('hemat20', $this->other->id, null, 400_000)->problem)->toBe('wrong_hotel');

    // Kotak aktif yang tidak dicentang membuat kode nonaktif. Potongan persen menyimpan batasnya, dan minimal transaksinya
    // boleh lebih kecil dari angka persennya.
    $this->actingAs($this->staff, 'staff')->post('/admin/promo-codes', promoForm([
        'code' => 'PERSEN15', 'discount_type' => 'percent', 'discount_value' => '15%', 'max_discount' => 'Rp75.000', 'min_spend' => '10', 'is_active' => '',
    ]))->assertSessionHasNoErrors();
    expect(PromoCode::query()->where('code', 'PERSEN15')->sole()->only(['discount_type', 'discount_value', 'max_discount', 'min_spend', 'is_active']))
        ->toBe(['discount_type' => PromoDiscountType::Percent, 'discount_value' => 15, 'max_discount' => 75_000, 'min_spend' => 10, 'is_active' => false])
        ->and($discounts->promo('PERSEN15', $this->hotel->id, null, 400_000)->problem)->toBe('not_found');
});

it('hanya super admin yang membuat dan mengubah kode untuk semua hotel', function (): void {
    $admin = Staff::factory()->superAdmin()->create();
    $this->actingAs($admin, 'staff')->get('/admin/promo-codes/create')
        ->assertOk()
        ->assertSee('<option value="hotel" selected>Hotel Satu</option>', false)
        ->assertSee('<option value="all" >Semua hotel</option>', false);
    $this->actingAs($admin, 'staff')->post('/admin/promo-codes', promoForm(['code' => 'SEMUA', 'scope' => 'all']))->assertSessionHasNoErrors();
    $all = PromoCode::query()->where('code', 'SEMUA')->sole();
    expect($all->hotel_id)->toBeNull();

    // Staf hotel hanya melihat rinciannya, tanpa formulir, dan tidak bisa mengubah atau menghapusnya.
    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/create')
        ->assertDontSee('id="scope"', false)
        ->assertSeeInOrder(['Berlaku di', 'Hotel Satu']);
    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$all->id.'/edit')
        ->assertOk()
        ->assertSee('Kode ini berlaku di semua hotel, jadi hanya super admin yang bisa mengubahnya.')
        ->assertSeeInOrder(['Potongan', 'Rp20.000', 'Kuota', 'Tanpa batas', 'Batas per member', '1 kali'])
        ->assertDontSee('id="promo-form"', false)
        ->assertDontSee('id="promo-delete"', false);
    $this->actingAs($this->staff, 'staff')->put('/admin/promo-codes/'.$all->id, promoForm(['code' => 'SEMUA', 'discount_value' => '1000']))->assertForbidden();
    $this->actingAs($this->staff, 'staff')->delete('/admin/promo-codes/'.$all->id)->assertForbidden();
    expect($all->fresh()?->discount_value)->toBe(20_000);

    // Super admin bisa menjadikannya kode hotel aktif.
    $this->actingAs($admin, 'staff')->get('/admin/promo-codes/'.$all->id.'/edit')->assertSee('<option value="all" selected>Semua hotel</option>', false);
    $this->actingAs($admin, 'staff')->put('/admin/promo-codes/'.$all->id, promoForm(['code' => 'SEMUA', 'scope' => 'hotel']))
        ->assertSessionHas('status', 'Kode promo disimpan.');
    expect($all->fresh()?->hotel_id)->toBe($this->hotel->id);
});

it('menolak isian kode promo yang tidak sah', function (array $overrides, string $field, string $message): void {
    promoCode(['code' => 'SUDAHADA', 'hotel_id' => $this->other->id]);

    $this->actingAs($this->staff, 'staff')->post('/admin/promo-codes', promoForm($overrides))->assertSessionHasErrors([$field => $message]);

    expect(PromoCode::query()->count())->toBe(1);
})->with([
    'kode kosong' => [['code' => ' '], 'code', 'Kode wajib diisi.'],
    'kode dengan tanda lain' => [['code' => 'HEMAT20%'], 'code', 'Kode hanya boleh berisi huruf, angka, dan tanda hubung, 3 sampai 30 karakter.'],
    'kode terlalu pendek' => [['code' => 'AB'], 'code', 'Kode hanya boleh berisi huruf, angka, dan tanda hubung, 3 sampai 30 karakter.'],
    'kode terlalu panjang' => [['code' => str_repeat('A', 31)], 'code', 'Kode hanya boleh berisi huruf, angka, dan tanda hubung, 3 sampai 30 karakter.'],
    'kode milik hotel lain' => [['code' => 'sudahada'], 'code', 'Kode ini sudah dipakai kode promo lain.'],
    'jenis potongan tidak ada' => [['discount_type' => 'bonus'], 'discount_type', 'Jenis potongan yang dipilih tidak tersedia.'],
    'potongan kosong' => [['discount_value' => ''], 'discount_value', 'Potongan wajib diisi.'],
    'potongan nol' => [['discount_value' => '0'], 'discount_value', 'Potongan harus antara Rp1 dan Rp100.000.000.'],
    'potongan negatif' => [['discount_value' => '-5000'], 'discount_value', 'Potongan harus antara Rp1 dan Rp100.000.000.'],
    'potongan nominal terlalu besar' => [['discount_value' => 'Rp100.000.001'], 'discount_value', 'Potongan harus antara Rp1 dan Rp100.000.000.'],
    'potongan persen 100' => [['discount_type' => 'percent', 'discount_value' => '100'], 'discount_value', 'Potongan persen harus antara 1 dan 99.'],
    'batas potongan nol' => [['discount_type' => 'percent', 'discount_value' => '10', 'max_discount' => '0'], 'max_discount', 'Batas potongan harus antara Rp1 dan Rp100.000.000.'],
    'minimal transaksi nol' => [['min_spend' => '0'], 'min_spend', 'Minimal transaksi harus antara Rp1 dan Rp100.000.000.'],
    'minimal transaksi tidak lebih dari potongan' => [['discount_value' => '50000', 'min_spend' => '50.000'], 'min_spend', 'Minimal transaksi harus lebih besar dari potongannya, karena potongan tidak boleh menghabiskan seluruh pesanan.'],
    'tanggal mulai tidak sah' => [['starts_on' => '10/12/2026'], 'starts_on', 'Tanggal mulai harus berformat Y-m-d.'],
    'tanggal berakhir sebelum mulai' => [['starts_on' => '2026-12-10', 'ends_on' => '2026-12-09'], 'ends_on', 'Tanggal berakhir tidak boleh sebelum tanggal mulai.'],
    'kuota nol' => [['quota' => '0'], 'quota', 'Kuota harus antara 1 dan 100.000.'],
    'batas per member nol' => [['per_member_limit' => '0'], 'per_member_limit', 'Batas per member harus antara 1 dan 100.'],
    'batas per member terlalu besar' => [['per_member_limit' => '101'], 'per_member_limit', 'Batas per member harus antara 1 dan 100.'],
    'keterangan terlalu panjang' => [['description' => str_repeat('a', 192)], 'description', 'Keterangan paling banyak 191 karakter.'],
]);

it('menampilkan galat di isiannya dan menyimpan isian yang diketik', function (): void {
    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/create')
        ->assertOk()
        ->assertSee('<title>Tambah kode promo — Panel Admin</title>', false)
        ->assertSee('value="fixed" checked', false)
        ->assertSee('name="is_active" value="1" class="mt-0.5" checked', false)
        ->assertSee('value="'.today()->toDateString().'"', false)
        ->assertDontSee('aria-invalid', false);

    $this->actingAs($this->staff, 'staff')->from('/admin/promo-codes/create')->post('/admin/promo-codes', promoForm([
        'code' => 'hemat 20%', 'discount_type' => 'percent', 'discount_value' => '150', 'description' => 'Uji galat', 'is_active' => '',
    ]))->assertRedirect('/admin/promo-codes/create');

    $html = $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/create')
        ->assertSee('aria-describedby="code-hint code-error"', false)
        ->assertSee('<p id="code-error" class="mt-1 text-sm text-red-700">Kode hanya boleh berisi huruf, angka, dan tanda hubung, 3 sampai 30 karakter.</p>', false)
        ->assertSee('value="HEMAT20%"', false)
        ->assertSee('aria-describedby="discount_value-hint discount_value-error"', false)
        ->assertSee('Potongan persen harus antara 1 dan 99.')
        ->assertSee('value="percent" checked', false)
        ->assertDontSee('value="fixed" checked', false)
        ->assertSee('value="Uji galat"', false)
        ->assertSee('aria-describedby="description-hint"', false)
        ->assertSee('name="is_active" value="1" class="mt-0.5" >', false)
        ->getContent();

    expect($html)->toMatch('/<input id="code"[^>]*aria-invalid="true"/')
        ->toMatch('/<input id="discount_value"[^>]*aria-invalid="true"/')
        ->not->toMatch('/<input id="description"[^>]*aria-invalid/');
});

it('mengubah kode, tetapi teks kode yang sudah dipakai booking tidak bisa diganti', function (): void {
    $code = promoCode(['code' => 'LAMA', 'hotel_id' => $this->hotel->id]);
    $update = fn (array $overrides) => $this->actingAs($this->staff, 'staff')->put('/admin/promo-codes/'.$code->id, promoForm($overrides));

    // Belum dipakai: teks kode boleh diganti, dan potongan persen menyimpan batasnya.
    $update(['code' => 'BARU', 'discount_type' => 'percent', 'discount_value' => '10', 'max_discount' => '50000'])
        ->assertRedirect(route('admin.promo-codes.edit', ['promoCode' => $code->id]))
        ->assertSessionHas('status', 'Kode promo disimpan.');
    expect($code->fresh()?->only(['code', 'discount_type', 'discount_value', 'max_discount']))
        ->toBe(['code' => 'BARU', 'discount_type' => PromoDiscountType::Percent, 'discount_value' => 10, 'max_discount' => 50_000]);

    // Kembali ke potongan nominal: batas potongannya dibuang.
    $update(['code' => 'BARU', 'discount_value' => '25000', 'max_discount' => '50000'])->assertSessionHasNoErrors();
    expect($code->fresh()?->only(['discount_type', 'discount_value', 'max_discount']))
        ->toBe(['discount_type' => PromoDiscountType::Fixed, 'discount_value' => 25_000, 'max_discount' => null]);

    // Setelah dipakai booking, juga yang sudah kedaluwarsa, teksnya terkunci. Aturan lainnya tetap bisa diubah, dan potongan
    // yang sudah tercatat di booking tidak berubah.
    $booking = bookNights($this->room, [today()->addDays(10)->toDateString()], 1, BookingStatus::Expired);
    usePromo($booking, $code->fresh() ?? $code, 25_000);
    $html = $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$code->id.'/edit')
        ->assertSee('Sudah dipakai booking, jadi tidak bisa diganti.')
        ->getContent();
    expect($html)->toMatch('/<input id="code"[^>]*\sreadonly[\s>]/');
    $update(['code' => 'GANTI'])->assertSessionHasErrors(['code' => 'Kode yang sudah dipakai booking tidak bisa diganti.']);
    $update(['code' => 'baru', 'discount_value' => '30000'])->assertSessionHas('status', 'Kode promo disimpan.');
    expect($code->fresh()?->only(['code', 'discount_value']))->toBe(['code' => 'BARU', 'discount_value' => 30_000])
        ->and($booking->discounts()->sole()->amount)->toBe(25_000);
});

it('menampilkan pemakaian kode dan booking hotel aktif yang memakainya', function (): void {
    Permission::findOrCreate('bookings.manage', 'staff');
    $this->staff->givePermissionTo('bookings.manage');
    $code = promoCode(['code' => 'SEMUA', 'quota' => 10]);
    $paid = bookNights($this->room, [today()->addDays(10)->toDateString()], 1, BookingStatus::Paid);
    $paid->forceFill(['guest_name' => 'Tamu Lunas'])->save();
    usePromo($paid, $code, 50_000);
    $expired = bookNights($this->room, [today()->addDays(11)->toDateString()], 1, BookingStatus::Expired);
    $expired->forceFill(['guest_name' => 'Tamu Kedaluwarsa'])->save();
    usePromo($expired, $code, 40_000);
    $foreign = bookNights($this->otherRoom, [today()->addDays(12)->toDateString()], 1, BookingStatus::Pending);
    $foreign->forceFill(['guest_name' => 'Tamu Hotel Lain'])->save();
    usePromo($foreign, $code, 30_000);
    $otherCode = promoCode(['code' => 'LAIN', 'hotel_id' => $this->hotel->id]);
    $unrelated = bookNights($this->room, [today()->addDays(13)->toDateString()], 1, BookingStatus::Paid);
    usePromo($unrelated, $otherCode);

    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$code->id.'/edit')
        ->assertOk()
        // Pemakaian dihitung dari booking yang masih menunggu atau lunas di semua hotel.
        ->assertSee('Dipakai 2 kali oleh booking yang masih menunggu bayar atau lunas, dari kuota 10.')
        ->assertSeeInOrder([$expired->code, 'Tamu Kedaluwarsa', 'Kedaluwarsa', 'Rp40.000', $paid->code, 'Tamu Lunas', 'Lunas', 'Rp50.000'])
        ->assertSee('href="'.route('admin.bookings.show', ['code' => $paid->code]).'"', false)
        ->assertDontSee($foreign->code)
        ->assertDontSee('Tamu Hotel Lain')
        ->assertDontSee($unrelated->code);

    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$otherCode->id.'/edit')
        ->assertSee('Dipakai 1 kali oleh booking yang masih menunggu bayar atau lunas.')
        ->assertSee($unrelated->code);

    // Tanpa pemakaian di hotel ini.
    $fresh = promoCode(['code' => 'BARU', 'hotel_id' => $this->hotel->id]);
    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$fresh->id.'/edit')
        ->assertSee('Dipakai 0 kali')
        ->assertSee('Belum ada booking di hotel ini yang memakai kode ini.');
});

it('membagi booking pemakaian per 25', function (): void {
    $code = promoCode(['code' => 'RAMAI', 'hotel_id' => $this->hotel->id]);
    $bookings = [];
    foreach (range(1, 26) as $day) {
        $booking = bookNights($this->room, [today()->addDays($day)->toDateString()], 1, BookingStatus::Paid);
        usePromo($booking, $code);
        $bookings[] = $booking->code;
    }

    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$code->id.'/edit')
        ->assertSee('Dipakai 26 kali')
        ->assertSee($bookings[25])
        ->assertSee($bookings[1])
        ->assertDontSee($bookings[0])
        ->assertSee('page=2#pemakaian', false);
    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$code->id.'/edit?page=2')
        ->assertSee($bookings[0])
        ->assertDontSee($bookings[1]);
});

it('menghapus kode yang belum pernah dipakai, dan menolak kode yang sudah dipakai', function (): void {
    $unused = promoCode(['code' => 'BELUM', 'hotel_id' => $this->hotel->id]);
    $used = promoCode(['code' => 'SUDAH', 'hotel_id' => $this->hotel->id]);
    usePromo(bookNights($this->room, [today()->addDays(10)->toDateString()], 1, BookingStatus::Expired), $used);

    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$unused->id.'/edit')->assertSee('id="promo-delete"', false);
    $this->actingAs($this->staff, 'staff')->delete('/admin/promo-codes/'.$unused->id)
        ->assertRedirect(route('admin.promo-codes.index'))
        ->assertSessionHas('status', 'Kode promo BELUM dihapus.');
    expect(PromoCode::query()->whereKey($unused->id)->exists())->toBeFalse();

    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$used->id.'/edit')
        ->assertDontSee('id="promo-delete"', false)
        ->assertSee('Kode yang sudah dipakai booking tidak bisa dihapus, karena potongan booking merujuknya.');
    $this->actingAs($this->staff, 'staff')->delete('/admin/promo-codes/'.$used->id)
        ->assertRedirect(route('admin.promo-codes.edit', ['promoCode' => $used->id]))
        ->assertSessionHas('error', 'Kode SUDAH sudah dipakai booking, jadi tidak bisa dihapus. Nonaktifkan saja supaya tidak bisa dipakai lagi.');
    expect(PromoCode::query()->whereKey($used->id)->exists())->toBeTrue();
});

it('menjawab 404 untuk kode hotel lain dan meminta hak kode promo', function (): void {
    $foreign = promoCode(['code' => 'HOTELDUA', 'hotel_id' => $this->other->id]);
    $this->actingAs($this->staff, 'staff')->get('/admin/promo-codes/'.$foreign->id.'/edit')->assertNotFound();
    $this->actingAs($this->staff, 'staff')->put('/admin/promo-codes/'.$foreign->id, promoForm(['code' => 'HOTELDUA']))->assertNotFound();
    $this->actingAs($this->staff, 'staff')->delete('/admin/promo-codes/'.$foreign->id)->assertNotFound();
    expect($foreign->fresh())->not->toBeNull();

    $code = promoCode(['code' => 'MILIK', 'hotel_id' => $this->hotel->id]);
    $menu = 'href="'.route('admin.promo-codes.index').'"';
    $without = Staff::factory()->create();
    $without->hotels()->attach($this->hotel);
    $this->actingAs($without, 'staff')->get('/admin/promo-codes')->assertForbidden();
    $this->actingAs($without, 'staff')->get('/admin/promo-codes/create')->assertForbidden();
    $this->actingAs($without, 'staff')->post('/admin/promo-codes', promoForm(['code' => 'TANPAHAK']))->assertForbidden();
    $this->actingAs($without, 'staff')->get('/admin/promo-codes/'.$code->id.'/edit')->assertForbidden();
    $this->actingAs($without, 'staff')->put('/admin/promo-codes/'.$code->id, promoForm(['code' => 'MILIK']))->assertForbidden();
    $this->actingAs($without, 'staff')->delete('/admin/promo-codes/'.$code->id)->assertForbidden();
    $this->actingAs($without, 'staff')->get('/admin')->assertOk()->assertDontSee($menu, false);
    $this->actingAs($this->staff, 'staff')->get('/admin')->assertOk()->assertSee($menu, false);

    // Staf yang belum ditugaskan ke hotel mana pun tidak punya hotel aktif.
    $unassigned = Staff::factory()->create();
    $unassigned->assignRole('staf-promo');
    $this->actingAs($unassigned, 'staff')->get('/admin/promo-codes')->assertForbidden();
    $this->actingAs($unassigned, 'staff')->get('/admin/promo-codes/create')->assertForbidden();
    expect(PromoCode::query()->where('code', 'TANPAHAK')->exists())->toBeFalse()
        ->and($code->fresh()?->code)->toBe('MILIK');
});

it('mencatat penambahan, perubahan, dan penghapusan kode promo di jejaknya', function (): void {
    $period = fn (int $months): string => today()->translatedFormat('j M Y').' – '.today()->addMonths($months)->translatedFormat('j M Y');
    $this->actingAs($this->staff, 'staff')->post('/admin/promo-codes', promoForm())->assertSessionHasNoErrors();
    $code = PromoCode::query()->where('code', 'HEMAT20')->sole();
    $url = '/admin/promo-codes/'.$code->id;
    $changed = promoForm([
        'description' => 'Akhir tahun', 'discount_type' => 'percent', 'discount_value' => '15', 'max_discount' => 'Rp75.000',
        'min_spend' => 'Rp200.000', 'ends_on' => today()->addMonths(2)->toDateString(), 'quota' => '10', 'per_member_limit' => '2',
        'is_active' => '',
    ]);

    $this->actingAs($this->staff, 'staff')->put($url, $changed)->assertSessionHasNoErrors();
    $this->actingAs($this->staff, 'staff')->put($url, $changed)->assertSessionHasNoErrors();

    $entries = Activity::query()->inLog(PromoCodeController::LOG)->forSubject($code)->orderBy('id')->get()
        ->map(fn (Activity $entry): array => [$entry->event, $entry->description, $entry->getProperty('label'), $entry->getProperty('hotel_id'), $entry->getProperty('changes'), $entry->causer_id])
        ->all();
    expect($entries)->toBe([
        ['created', 'Kode promo ditambahkan', 'HEMAT20', $this->hotel->id, ['Potongan: Rp20.000', 'Masa berlaku: '.$period(1), 'Berlaku di: Hotel Satu'], $this->staff->id],
        ['updated', 'Kode promo diubah', 'HEMAT20', $this->hotel->id, [
            'Keterangan: — → Akhir tahun', 'Potongan: Rp20.000 → 15%, paling banyak Rp75.000', 'Minimal transaksi: — → Rp200.000',
            'Masa berlaku: '.$period(1).' → '.$period(2), 'Kuota: Tanpa batas → 10', 'Batas per member: 1 kali → 2 kali', 'Dinonaktifkan',
        ], $this->staff->id],
    ]);

    $this->actingAs($this->staff, 'staff')->get($url.'/edit')->assertOk()
        ->assertSeeInOrder(['Riwayat perubahan', 'Kode promo diubah', 'Kuota: Tanpa batas → 10', 'Kode promo ditambahkan']);

    // Super admin menjadikannya kode untuk semua hotel, lalu menghapusnya.
    $admin = Staff::factory()->superAdmin()->create();
    $this->actingAs($admin, 'staff')->put($url, ['scope' => 'all'] + $changed)->assertSessionHasNoErrors();
    $this->actingAs($admin, 'staff')->delete($url)->assertRedirect(route('admin.promo-codes.index'));

    $last = Activity::query()->inLog(PromoCodeController::LOG)->orderBy('id')->get()->slice(-2)->values();
    expect([$last[0]->getProperty('changes'), $last[0]->getProperty('hotel_id'), $last[0]->causer_id])->toBe([['Berlaku di: Hotel Satu → Semua hotel'], null, $admin->id])
        ->and([$last[1]->event, $last[1]->description, $last[1]->getProperty('label')])->toBe(['deleted', 'Kode promo dihapus', 'HEMAT20']);
});
