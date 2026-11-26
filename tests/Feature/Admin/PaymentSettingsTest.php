<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentSettingsHistory;
use App\Domain\Payment\PaymentTerms;
use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->admin = Staff::factory()->superAdmin()->create(['first_name' => 'Admin', 'last_name' => 'Utama']);
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua']);
    $this->account = PaymentAccount::query()->create([
        'gateway' => GatewayCode::Doku, 'hotel_id' => null, 'client_id' => 'klien-rahasia-uji', 'secret_key' => 'kunci-rahasia-uji',
        'fee' => 0, 'due_minutes' => 30, 'is_active' => true,
    ]);
});

/**
 * Akun Doku khusus sebuah hotel.
 */
function hotelPaymentAccount(Hotel $hotel, int $fee, int $dueMinutes, bool $active = true): PaymentAccount
{
    return PaymentAccount::query()->create([
        'gateway' => GatewayCode::Doku, 'hotel_id' => $hotel->id, 'client_id' => 'klien-hotel-uji', 'secret_key' => 'kunci-hotel-uji',
        'fee' => $fee, 'due_minutes' => $dueMinutes, 'is_active' => $active,
    ]);
}

it('menampilkan akun Doku tanpa kredensialnya', function (): void {
    $special = hotelPaymentAccount($this->hotel, 2_500, 45, active: false);
    $fake = PaymentAccount::query()->create(['gateway' => GatewayCode::Fake, 'client_id' => 'x', 'secret_key' => 'y', 'fee' => 7_777, 'due_minutes' => 15]);
    // Catatan log lain tidak ikut tampil di riwayat pembayaran.
    activity('hotels')->performedOn($this->hotel)->log('Data hotel diubah');

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')
        ->assertOk()
        ->assertSee('<title>Pembayaran — Panel Admin</title>', false)
        ->assertSeeInOrder(['Akun Doku untuk semua hotel', 'Dipakai semua hotel yang tidak punya akun khusus.', 'Aktif',
            'Akun Doku untuk Hotel Satu', 'Dipakai lebih dulu untuk Hotel Satu, menggantikan akun untuk semua hotel.', 'Nonaktif',
            'Akun nonaktif tidak dipakai checkout.'])
        ->assertSee('Client ID dan secret key tersimpan terenkripsi dan tidak ditampilkan di sini; keduanya hanya bisa diganti.')
        ->assertDontSee('klien-rahasia-uji')
        ->assertDontSee('kunci-rahasia-uji')
        ->assertDontSee('klien-hotel-uji')
        ->assertDontSee('kunci-hotel-uji')
        ->assertDontSee('id="akun-'.$fake->id.'"', false)
        ->assertSee('Belum ada perubahan yang tercatat.')
        ->getContent();

    $card = fn (PaymentAccount $account): string => Str::before(Str::after($html, 'id="akun-'.$account->id.'"'), '</section>');
    expect($card($this->account))->toMatch('~id="akun-\d+-fee".*?value="0".*?id="akun-\d+-due_minutes".*?value="30"~s')
        ->and($card($special))->toMatch('~id="akun-\d+-fee".*?value="2500".*?id="akun-\d+-due_minutes".*?value="45"~s');

    // Tanpa akun Doku, checkout memakai biaya Rp0 dan batas bayar bawaan.
    PaymentAccount::query()->where('gateway', GatewayCode::Doku)->delete();
    $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')
        ->assertOk()
        ->assertSee('Belum ada akun Doku, jadi checkout memakai biaya admin Rp0 dan batas bayar 30 menit.');
});

it('membuka pengaturan pembayaran hanya untuk super admin', function (): void {
    $requests = [
        ['get', '/admin/payment-settings'],
        ['put', '/admin/payment-settings/'.$this->account->id],
        ['post', '/admin/payment-settings'],
        ['put', '/admin/payment-settings/'.$this->account->id.'/credentials'],
        ['put', '/admin/payment-settings/'.$this->account->id.'/status'],
    ];

    foreach ($requests as [$method, $uri]) {
        $this->{$method}($uri)->assertRedirect(route('admin.login'));
    }

    // Semua hak modul tetap tidak cukup untuk mengatur pembayaran.
    Permissions::ensure(array_keys(Permissions::MODULES));
    $manager = Role::findOrCreate('Manajer', 'staff');
    $manager->syncPermissions(array_keys(Permissions::MODULES));
    $staff = Staff::factory()->create();
    $staff->assignRole($manager);
    $staff->hotels()->attach($this->hotel);

    foreach ($requests as [$method, $uri]) {
        $this->actingAs($staff, 'staff')->{$method}($uri, ['fee' => '5000', 'due_minutes' => '45'])->assertForbidden();
    }

    $menu = 'href="'.route('admin.payment-settings.index').'"';
    $this->actingAs($staff, 'staff')->get('/admin')->assertOk()->assertDontSee($menu, false);
    $this->actingAs($this->admin, 'staff')->get('/admin')->assertOk()->assertSee($menu, false);
    expect($this->account->fresh()?->only(['fee', 'due_minutes', 'is_active']))->toBe(['fee' => 0, 'due_minutes' => 30, 'is_active' => true])
        ->and($this->account->fresh()?->secret_key)->toBe('kunci-rahasia-uji')
        ->and(PaymentAccount::query()->count())->toBe(1);
});

it('mengubah biaya admin dan batas bayar untuk booking baru lalu mencatatnya', function (): void {
    $url = '/admin/payment-settings/'.$this->account->id;
    $form = ['form' => 'account-'.$this->account->id, 'fee' => 'Rp5.000', 'due_minutes' => '45'];

    $this->actingAs($this->admin, 'staff')->put($url, $form)
        ->assertRedirect(route('admin.payment-settings.index').'#akun-'.$this->account->id)
        ->assertSessionHas('status', 'Pengaturan pembayaran disimpan. Perubahan berlaku untuk booking baru.');

    $account = $this->account->fresh();
    $terms = PaymentTerms::forHotel($this->hotel->id);
    expect($account?->only(['fee', 'due_minutes', 'is_active']))->toBe(['fee' => 5_000, 'due_minutes' => 45, 'is_active' => true])
        ->and($account?->client_id)->toBe('klien-rahasia-uji')
        ->and($account?->secret_key)->toBe('kunci-rahasia-uji')
        ->and([$terms->fee, $terms->dueMinutes])->toBe([5_000, 45]);

    $entry = Activity::query()->inLog(PaymentSettingsHistory::LOG)->sole();
    expect($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->subject_id)->toBe($this->account->id)
        ->and($entry->getProperty('changes'))->toBe(['Biaya admin: Rp0 → Rp5.000', 'Batas bayar: 30 → 45 menit'])
        ->and((string) json_encode($entry->properties))->not->toContain('rahasia');

    // Tanpa perubahan tidak ada catatan baru; mengubah satu nilai hanya mencatat nilai itu.
    $this->actingAs($this->admin, 'staff')->put($url, $form)->assertSessionHasNoErrors();
    $this->actingAs($this->admin, 'staff')->put($url, ['fee' => '0'] + $form)->assertSessionHasNoErrors();
    expect(Activity::query()->inLog(PaymentSettingsHistory::LOG)->orderBy('id')->get()->map(fn (Activity $item): mixed => $item->getProperty('changes'))->all())
        ->toBe([['Biaya admin: Rp0 → Rp5.000', 'Batas bayar: 30 → 45 menit'], ['Biaya admin: Rp5.000 → Rp0']]);

    $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')
        ->assertSeeInOrder(['Riwayat perubahan', 'Pengaturan pembayaran diubah, akun semua hotel', 'Biaya admin: Rp5.000 → Rp0', 'Admin Utama',
            'Biaya admin: Rp0 → Rp5.000', 'Batas bayar: 30 → 45 menit', 'Admin Utama']);
});

it('mengubah akun khusus hotel tanpa mengubah akun untuk semua hotel', function (): void {
    $special = hotelPaymentAccount($this->hotel, 2_500, 45);

    $this->actingAs($this->admin, 'staff')->put('/admin/payment-settings/'.$special->id, ['fee' => '3000', 'due_minutes' => '60'])
        ->assertRedirect(route('admin.payment-settings.index').'#akun-'.$special->id);

    $mine = PaymentTerms::forHotel($this->hotel->id);
    $others = PaymentTerms::forHotel($this->other->id);
    expect([$mine->fee, $mine->dueMinutes])->toBe([3_000, 60])
        ->and([$others->fee, $others->dueMinutes])->toBe([0, 30])
        ->and($this->account->fresh()?->only(['fee', 'due_minutes']))->toBe(['fee' => 0, 'due_minutes' => 30]);

    $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')
        ->assertSee('Pengaturan pembayaran diubah, akun Hotel Satu');
});

it('menolak biaya admin dan batas bayar yang tidak sah', function (): void {
    $url = '/admin/payment-settings/'.$this->account->id;
    $bag = 'account-'.$this->account->id;
    $fee = 'Biaya admin harus antara Rp0 dan Rp100.000.';
    $due = 'Batas bayar harus antara 10 dan 1.440 menit.';

    foreach ([
        [['fee' => ''], 'fee', 'Biaya admin wajib diisi.'],
        [['fee' => 'lima ribu'], 'fee', 'Biaya admin harus berupa bilangan bulat.'],
        [['fee' => '-1'], 'fee', $fee],
        [['fee' => 'Rp100.001'], 'fee', $fee],
        [['due_minutes' => ''], 'due_minutes', 'Batas bayar wajib diisi.'],
        [['due_minutes' => '1,5'], 'due_minutes', 'Batas bayar harus berupa bilangan bulat.'],
        [['due_minutes' => '9'], 'due_minutes', $due],
        [['due_minutes' => '1441'], 'due_minutes', $due],
    ] as [$overrides, $field, $message]) {
        $this->actingAs($this->admin, 'staff')->put($url, $overrides + ['form' => $bag, 'fee' => '0', 'due_minutes' => '30'])
            ->assertSessionHasErrorsIn($bag, [$field => $message]);
    }

    // Batasnya sendiri diterima.
    $this->actingAs($this->admin, 'staff')->put($url, ['fee' => 'Rp100.000', 'due_minutes' => '1440'])->assertSessionHasNoErrors();
    expect($this->account->fresh()?->only(['fee', 'due_minutes']))->toBe(['fee' => 100_000, 'due_minutes' => 1_440]);
    $this->actingAs($this->admin, 'staff')->put($url, ['fee' => '0', 'due_minutes' => '10'])->assertSessionHasNoErrors();
    expect($this->account->fresh()?->only(['fee', 'due_minutes']))->toBe(['fee' => 0, 'due_minutes' => 10]);
});

it('menampilkan galat di kartu akunnya dengan isian yang tadi dikirim', function (): void {
    $special = hotelPaymentAccount($this->hotel, 2_500, 45);

    $html = $this->actingAs($this->admin, 'staff')->from('/admin/payment-settings')->followingRedirects()
        ->put('/admin/payment-settings/'.$special->id, ['form' => 'account-'.$special->id, 'fee' => 'Rp200.000', 'due_minutes' => '60'])
        ->assertOk()
        ->getContent();

    $card = fn (PaymentAccount $account): string => Str::before(Str::after($html, 'id="akun-'.$account->id.'"'), '</section>');
    expect($card($special))->toContain('Biaya admin harus antara Rp0 dan Rp100.000.')
        ->toContain('aria-invalid="true"')
        ->toMatch('~value="200000".*?value="60"~s')
        ->and($card($this->account))->not->toContain('Biaya admin harus antara')
        ->toMatch('~value="0".*?value="30"~s')
        ->and($special->fresh()?->only(['fee', 'due_minutes']))->toBe(['fee' => 2_500, 'due_minutes' => 45]);
});

it('mencatat pelaku perubahan pembayaran yang diberikan, bukan staf yang sedang masuk', function (): void {
    $actor = Staff::factory()->create();
    $this->actingAs($this->admin, 'staff');

    app(PaymentSettingsHistory::class)->record($this->account, $actor, ['Biaya admin: Rp0 → Rp1.000']);

    $entry = Activity::query()->inLog(PaymentSettingsHistory::LOG)->sole();
    expect($entry->causer_id)->toBe($actor->id)
        ->and($entry->event)->toBe('updated')
        ->and($entry->description)->toBe('Pengaturan pembayaran diubah');
});

it('menjawab 404 untuk akun yang tidak ada atau bukan akun Doku', function (): void {
    $fake = PaymentAccount::query()->create(['gateway' => GatewayCode::Fake, 'client_id' => 'x', 'secret_key' => 'y', 'fee' => 7_777, 'due_minutes' => 15]);

    foreach ([$fake->id, 99999] as $id) {
        $this->actingAs($this->admin, 'staff')->put('/admin/payment-settings/'.$id, ['fee' => '0', 'due_minutes' => '30'])->assertNotFound();
    }

    expect($fake->fresh()?->fee)->toBe(7_777)
        ->and(Activity::query()->inLog(PaymentSettingsHistory::LOG)->count())->toBe(0);
});
