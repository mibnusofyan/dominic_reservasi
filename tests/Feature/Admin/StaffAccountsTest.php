<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use App\Domain\Staff\StaffEvent;
use App\Domain\Staff\StaffHistory;
use App\Notifications\StaffAccountCreated;
use App\Notifications\StaffResetPassword;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Notification::fake();
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua']);
    $this->admin = Staff::factory()->superAdmin()->create(['first_name' => 'Admin', 'last_name' => 'Utama', 'email' => 'admin@contoh.test']);
    Permissions::ensure(['bookings.manage']);
    $this->front = Role::findOrCreate('Resepsionis', 'staff');
    $this->front->syncPermissions(['bookings.manage']);
    $this->sales = Role::findOrCreate('Pemasaran', 'staff');
});

it('menampilkan staf beserta posisi, hotel, password, dan statusnya', function (): void {
    $rina = Staff::factory()->create(['first_name' => 'Rina', 'last_name' => 'Wati', 'email' => 'rina@contoh.test']);
    $rina->assignRole($this->front);
    $rina->hotels()->attach($this->hotel);
    $budi = Staff::factory()->withoutPassword()->create(['first_name' => 'Budi', 'last_name' => null]);
    $budi->assignRole($this->sales);
    $budi->hotels()->attach([$this->other->id, $this->hotel->id]);
    $citra = Staff::factory()->superAdmin()->withoutPassword()->create(['first_name' => 'Citra', 'last_name' => 'Lama']);
    $andi = Staff::factory()->inactive()->withoutPassword()->create(['first_name' => 'Andi', 'last_name' => 'Keluar']);
    $andi->assignRole($this->front);
    Staff::factory()->create(['first_name' => 'Terhapus'])->delete();

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/staff')
        ->assertOk()
        ->assertSee('<title>Staf — Panel Admin</title>', false)
        // Staf aktif lebih dulu menurut nama, staf nonaktif di akhir.
        ->assertSeeInOrder(['Admin Utama</a>', '(Anda)', 'Budi</a>', 'Citra Lama</a>', 'Rina Wati</a>', 'Andi Keluar</a>'], false)
        // Staf nonaktif yang belum punya password tidak ikut dihitung.
        ->assertSee('2 staf aktif belum membuat password, jadi belum bisa masuk.')
        ->assertDontSee('Terhapus')
        ->getContent();

    $row = fn (Staff $staff): string => Str::before(Str::after($html, 'id="staf-'.$staff->id.'"'), '</tr>');
    expect($row($rina))->toContain('rina@contoh.test')->toContain('Resepsionis')->toContain('Hotel Satu')->toContain('Sudah dibuat')
        ->toContain('Aktif')->not->toContain('Nonaktif')->not->toContain('(Anda)')
        ->and($row($budi))->toContain('Pemasaran')->toContain('Hotel Satu, Hotel Dua')->toContain('Belum dibuat')
        ->and($row($citra))->toContain('Super admin')->toContain('Semua hotel')->toContain('Belum dibuat')
        ->and($row($andi))->toContain('Nonaktif')->toContain('Belum ada hotel');
});

it('membuka halaman staf dan posisi hanya untuk super admin', function (): void {
    $target = Staff::factory()->create();
    $requests = [
        ['get', '/admin/staff'], ['get', '/admin/staff/create'], ['post', '/admin/staff'],
        ['get', '/admin/staff/'.$target->id.'/edit'], ['put', '/admin/staff/'.$target->id], ['post', '/admin/staff/'.$target->id.'/password-link'],
        ['get', '/admin/positions'], ['get', '/admin/positions/create'], ['post', '/admin/positions'],
        ['get', '/admin/positions/'.$this->front->id.'/edit'], ['put', '/admin/positions/'.$this->front->id],
        ['delete', '/admin/positions/'.$this->front->id],
    ];

    foreach ($requests as [$method, $uri]) {
        $this->{$method}($uri)->assertRedirect(route('admin.login'));
    }

    // Semua hak modul, ditambah staff.manage dari data impor, tetap tidak cukup untuk mengatur hak akses.
    Permissions::ensure([...array_keys(Permissions::MODULES), 'staff.manage']);
    $manager = Role::findOrCreate('Manajer', 'staff');
    $manager->syncPermissions([...array_keys(Permissions::MODULES), 'staff.manage']);
    $staff = Staff::factory()->create();
    $staff->assignRole($manager);
    $staff->hotels()->attach($this->hotel);

    foreach ($requests as [$method, $uri]) {
        $this->actingAs($staff, 'staff')->{$method}($uri)->assertForbidden();
    }

    $menu = ['href="'.route('admin.staff.index').'"', 'href="'.route('admin.positions.index').'"'];
    $page = $this->actingAs($staff, 'staff')->get('/admin')->assertOk();
    foreach ($menu as $link) {
        $page->assertDontSee($link, false);
    }
    $this->actingAs($this->admin, 'staff')->get('/admin')->assertOk()->assertSeeInOrder($menu, false);

    expect(Staff::query()->count())->toBe(3)
        ->and(Role::query()->whereKey($this->front->id)->exists())->toBeTrue();
    Notification::assertNothingSent();
});

it('menambahkan staf tanpa password lalu mengirim tautan untuk membuatnya', function (): void {
    $response = $this->actingAs($this->admin, 'staff')->post('/admin/staff', [
        'first_name' => 'Rina', 'last_name' => 'Wati', 'email' => ' Rina@Contoh.Test ',
        'position' => (string) $this->front->id, 'hotels' => [(string) $this->hotel->id], 'is_active' => '1',
    ]);

    $rina = Staff::query()->where('email', 'rina@contoh.test')->sole();
    $response->assertRedirect(route('admin.staff.edit', ['staff' => $rina->id]))
        ->assertSessionHas('status', 'Staf ditambahkan. Email berisi tautan untuk membuat password dikirim ke rina@contoh.test.');
    expect($rina->only(['first_name', 'last_name', 'is_active']))->toBe(['first_name' => 'Rina', 'last_name' => 'Wati', 'is_active' => true])
        ->and($rina->hasPassword())->toBeFalse()
        ->and($rina->getRoleNames()->all())->toBe(['Resepsionis'])
        ->and($rina->hotels->pluck('id')->all())->toBe([$this->hotel->id]);

    // Tautannya token reset password staf yang sah, dan mengarah ke panel admin.
    Notification::assertSentTo($rina, StaffAccountCreated::class, function (StaffAccountCreated $notification) use ($rina): bool {
        $mail = $notification->toMail($rina);

        return $mail->subject === 'Akun Panel Admin Anda sudah dibuat'
            && $mail->actionText === 'Buat password'
            && str_contains((string) $mail->actionUrl, '/admin/reset-password/'.$notification->token)
            && str_contains((string) $mail->actionUrl, 'email=rina%40contoh.test')
            && Password::broker('staff')->tokenExists($rina, $notification->token);
    });
    Notification::assertNotSentTo($rina, StaffResetPassword::class);

    expect(Activity::query()->inLog(StaffHistory::LOG)->forSubject($rina)->orderBy('id')->get()
        ->map(fn (Activity $entry): array => [$entry->description, $entry->causer_id])->all())
        ->toBe([['Akun staf dibuat', $this->admin->id], ['Tautan untuk mengatur password dikirim', $this->admin->id]]);
});

it('menambahkan super admin tanpa posisi dan hotel, serta staf nonaktif tanpa mengirim tautan', function (): void {
    $this->actingAs($this->admin, 'staff')->post('/admin/staff', [
        'first_name' => 'Dewi', 'email' => 'dewi@contoh.test', 'super_admin' => '1', 'position' => '', 'is_active' => '1',
    ])->assertSessionHasNoErrors();

    $dewi = Staff::query()->where('email', 'dewi@contoh.test')->sole();
    expect($dewi->getRoleNames()->all())->toBe([Staff::SUPER_ADMIN])
        ->and($dewi->hotels)->toBeEmpty()
        ->and($dewi->last_name)->toBeNull();
    Notification::assertSentTo($dewi, StaffAccountCreated::class);

    $response = $this->actingAs($this->admin, 'staff')->post('/admin/staff', [
        'first_name' => 'Eko', 'email' => 'eko@contoh.test', 'position' => (string) $this->sales->id, 'hotels' => [(string) $this->other->id],
    ]);

    $eko = Staff::query()->where('email', 'eko@contoh.test')->sole();
    $response->assertRedirect(route('admin.staff.edit', ['staff' => $eko->id]))
        ->assertSessionHas('status', 'Staf ditambahkan dalam keadaan nonaktif, jadi tautan untuk membuat password belum dikirim. Setelah akunnya diaktifkan, kirim tautannya dari halaman ini.');
    expect($eko->is_active)->toBeFalse()
        ->and($eko->getRoleNames()->all())->toBe(['Pemasaran']);
    Notification::assertCount(1);
    expect(Activity::query()->inLog(StaffHistory::LOG)->forSubject($eko)->pluck('description')->all())->toBe(['Akun staf dibuat']);
});

it('menolak isian staf yang tidak sah', function (): void {
    Staff::factory()->create(['email' => 'rina@contoh.test']);
    $memberRole = Role::query()->create(['name' => 'tamu-istimewa', 'guard_name' => 'member']);
    $superAdmin = Role::findByName(Staff::SUPER_ADMIN, 'staff');
    $valid = ['first_name' => 'Budi', 'email' => 'budi@contoh.test', 'position' => (string) $this->front->id, 'hotels' => [(string) $this->hotel->id], 'is_active' => '1'];

    foreach ([
        [['first_name' => ''], 'first_name', 'Nama depan wajib diisi.'],
        [['first_name' => str_repeat('a', 51)], 'first_name', 'Nama depan paling banyak 50 karakter.'],
        [['last_name' => str_repeat('a', 51)], 'last_name', 'Nama belakang paling banyak 50 karakter.'],
        [['email' => ''], 'email', 'Email wajib diisi.'],
        [['email' => 'bukan-email'], 'email', 'Email harus berupa alamat email yang benar.'],
        [['email' => 'rina@'.implode('.', array_fill(0, 15, 'bbbbbbbbb')).'.test'], 'email', 'Email paling banyak 150 karakter.'],
        [['email' => 'RINA@contoh.test'], 'email', 'Email ini sudah dipakai staf lain.'],
        [['position' => ''], 'position', 'Pilih posisi, atau jadikan staf ini super admin.'],
        [['position' => (string) $superAdmin->id], 'position', 'Posisi yang dipilih tidak tersedia.'],
        [['position' => (string) $memberRole->id], 'position', 'Posisi yang dipilih tidak tersedia.'],
        [['position' => '99999'], 'position', 'Posisi yang dipilih tidak tersedia.'],
        [['hotels' => []], 'hotels', 'Pilih paling sedikit satu hotel, atau jadikan staf ini super admin.'],
        [['hotels' => ['99999']], 'hotels.0', 'Hotel yang dipilih tidak tersedia.'],
    ] as [$overrides, $field, $message]) {
        $this->actingAs($this->admin, 'staff')->post('/admin/staff', $overrides + $valid)
            ->assertSessionHasErrors([$field => $message]);
    }

    expect(Staff::query()->count())->toBe(2);
    Notification::assertNothingSent();
});

it('menampilkan pesan salah dan isian sebelumnya di formulir staf', function (): void {
    Staff::factory()->create(['email' => 'rina@contoh.test']);

    $this->actingAs($this->admin, 'staff')->from(route('admin.staff.create'))->followingRedirects()
        ->post('/admin/staff', ['first_name' => 'Rina', 'email' => 'rina@contoh.test', 'position' => (string) $this->sales->id, 'hotels' => [(string) $this->other->id]])
        ->assertOk()
        ->assertSee('Email ini sudah dipakai staf lain.')
        ->assertSee('aria-describedby="email-hint email-error"', false)
        ->assertSee('<option value="'.$this->sales->id.'" selected>Pemasaran</option>', false)
        ->assertSee('name="hotels[]" value="'.$this->other->id.'" checked', false)
        ->assertDontSee('name="hotels[]" value="'.$this->hotel->id.'" checked', false)
        // Kotak "Aktif" yang tadi tidak dicentang tetap tidak dicentang.
        ->assertDontSee('name="is_active" value="1" class="mt-0.5" checked', false);
});

it('menawarkan posisi selain super admin dan semua hotel di formulir staf', function (): void {
    Hotel::factory()->inactive()->create(['name' => 'Hotel Tutup']);
    $rina = Staff::factory()->create();
    $rina->assignRole($this->sales);
    $rina->hotels()->attach($this->other);

    $this->actingAs($this->admin, 'staff')->get('/admin/staff/create')
        ->assertOk()
        ->assertSee('<title>Tambah staf — Panel Admin</title>', false)
        ->assertSeeInOrder(['<option value="">Tanpa posisi</option>', '>Pemasaran</option>', '>Resepsionis</option>'], false)
        ->assertDontSee('>'.Staff::SUPER_ADMIN.'</option>', false)
        ->assertSeeInOrder(['Hotel Satu', 'Hotel Dua', 'Hotel Tutup', '(nonaktif)'])
        ->assertSee('name="is_active" value="1" class="mt-0.5" checked', false)
        ->assertDontSee('name="super_admin" value="1" class="mt-0.5" checked', false)
        ->assertDontSee('id="password-link"', false);

    $this->actingAs($this->admin, 'staff')->get('/admin/staff/'.$rina->id.'/edit')
        ->assertOk()
        ->assertSee('<option value="'.$this->sales->id.'" selected>Pemasaran</option>', false)
        ->assertSee('name="hotels[]" value="'.$this->other->id.'" checked', false)
        ->assertDontSee('name="hotels[]" value="'.$this->hotel->id.'" checked', false)
        ->assertDontSee('<input type="hidden" name="is_active" value="1">', false);
});

it('mengubah data dan hak akses staf lalu mencatat perubahannya', function (): void {
    $rina = Staff::factory()->create(['first_name' => 'Rina', 'last_name' => 'Wati', 'email' => 'rina@contoh.test']);
    $rina->assignRole($this->front);
    // Hotel Dua ditugaskan lebih dulu, tetapi catatannya tetap menurut urutan hotel.
    $rina->hotels()->attach($this->other);

    $this->actingAs($this->admin, 'staff')->put('/admin/staff/'.$rina->id, [
        'first_name' => 'Rina', 'last_name' => 'Wulandari', 'email' => 'Rina.W@Contoh.Test',
        'position' => (string) $this->sales->id, 'hotels' => [(string) $this->hotel->id, (string) $this->other->id],
    ])->assertRedirect(route('admin.staff.edit', ['staff' => $rina->id]))
        ->assertSessionHas('status', 'Data staf disimpan.');

    $rina->refresh();
    expect($rina->only(['last_name', 'email', 'is_active']))->toBe(['last_name' => 'Wulandari', 'email' => 'rina.w@contoh.test', 'is_active' => false])
        ->and($rina->getRoleNames()->all())->toBe(['Pemasaran'])
        ->and($rina->hotels->pluck('id')->sort()->values()->all())->toBe([$this->hotel->id, $this->other->id]);

    // Menyimpan tanpa perubahan tidak menambah catatan.
    $same = ['first_name' => 'Rina', 'last_name' => 'Wulandari', 'email' => 'rina.w@contoh.test',
        'position' => (string) $this->sales->id, 'hotels' => [(string) $this->hotel->id, (string) $this->other->id]];
    $this->actingAs($this->admin, 'staff')->put('/admin/staff/'.$rina->id, $same)->assertSessionHasNoErrors();

    // Dijadikan super admin tanpa posisi dan hotel, sekaligus diaktifkan lagi.
    $this->actingAs($this->admin, 'staff')->put('/admin/staff/'.$rina->id, ['super_admin' => '1', 'position' => '', 'hotels' => [], 'is_active' => '1'] + $same)
        ->assertSessionHasNoErrors();
    expect($rina->refresh()->getRoleNames()->all())->toBe([Staff::SUPER_ADMIN])
        ->and($rina->hotels()->count())->toBe(0)
        ->and($rina->is_active)->toBeTrue();

    $entries = Activity::query()->inLog(StaffHistory::LOG)->forSubject($rina)->orderBy('id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries[0]->causer_id)->toBe($this->admin->id)
        ->and($entries[0]->getProperty('changes'))->toBe([
            'Nama: Rina Wati → Rina Wulandari', 'Email: rina@contoh.test → rina.w@contoh.test', 'Dinonaktifkan',
            'Posisi: Resepsionis → Pemasaran', 'Hotel: Hotel Satu, Hotel Dua',
        ])
        ->and($entries[1]->getProperty('changes'))->toBe(['Diaktifkan', 'Dijadikan super admin', 'Posisi: Pemasaran → —', 'Hotel: —']);

    $this->actingAs($this->admin, 'staff')->get('/admin/staff/'.$rina->id.'/edit')
        ->assertOk()
        ->assertSeeInOrder(['Riwayat akun', 'Data akun diubah', 'Dijadikan super admin', 'Admin Utama', 'Data akun diubah', 'Dinonaktifkan', 'Admin Utama']);
});

it('tidak membiarkan super admin menonaktifkan atau mencabut status super admin dirinya sendiri', function (): void {
    $own = ['first_name' => 'Admin', 'last_name' => 'Utama', 'email' => 'admin@contoh.test', 'position' => '', 'hotels' => []];
    $edit = '/admin/staff/'.$this->admin->id.'/edit';
    $lockedActive = 'name="is_active" value="1" class="mt-0.5" checked disabled';
    $lockedSuper = 'name="super_admin" value="1" class="mt-0.5" checked disabled';

    // Setelah permintaan yang ditolak, kedua kotak tetap tercentang walau isian sebelumnya tidak membawanya.
    $this->actingAs($this->admin, 'staff')->put('/admin/staff/'.$this->admin->id, ['super_admin' => '1'] + $own)
        ->assertSessionHasErrors(['is_active' => 'Anda tidak bisa menonaktifkan akun Anda sendiri.']);
    $this->actingAs($this->admin, 'staff')->get($edit)->assertSee($lockedActive, false)->assertSee($lockedSuper, false);
    $this->actingAs($this->admin, 'staff')->put('/admin/staff/'.$this->admin->id, [
        'is_active' => '1', 'position' => (string) $this->front->id, 'hotels' => [(string) $this->hotel->id],
    ] + $own)->assertSessionHasErrors(['super_admin' => 'Anda tidak bisa mencabut status super admin Anda sendiri.']);
    $this->actingAs($this->admin, 'staff')->get($edit)->assertSee($lockedActive, false)->assertSee($lockedSuper, false);

    expect($this->admin->refresh()->is_active)->toBeTrue()
        ->and($this->admin->isSuperAdmin())->toBeTrue()
        ->and($this->admin->hotels()->count())->toBe(0)
        ->and(Activity::query()->inLog(StaffHistory::LOG)->count())->toBe(0);

    // Formulir akunnya sendiri mengunci kedua kotak centang, dan perubahan lain tetap bisa disimpan.
    $this->actingAs($this->admin, 'staff')->get('/admin/staff/'.$this->admin->id.'/edit')
        ->assertOk()
        ->assertSee('(Anda)')
        ->assertSee('name="super_admin" value="1" class="mt-0.5" checked disabled', false)
        ->assertSee('<input type="hidden" name="super_admin" value="1">', false)
        ->assertSee('name="is_active" value="1" class="mt-0.5" checked disabled', false)
        ->assertSee('<input type="hidden" name="is_active" value="1">', false)
        ->assertSee('Anda tidak bisa mencabut status super admin Anda sendiri.')
        ->assertSee('Anda tidak bisa menonaktifkan akun Anda sendiri.');

    $this->actingAs($this->admin, 'staff')->put('/admin/staff/'.$this->admin->id, ['last_name' => 'Pusat', 'super_admin' => '1', 'is_active' => '1'] + $own)
        ->assertSessionHasNoErrors();
    expect($this->admin->refresh()->fullName())->toBe('Admin Pusat');

    // Super admin lain tetap bisa dinonaktifkan dan dicabut statusnya.
    $colleague = Staff::factory()->superAdmin()->create(['first_name' => 'Rekan', 'last_name' => 'Lama', 'email' => 'rekan@contoh.test']);
    $this->actingAs($this->admin, 'staff')->put('/admin/staff/'.$colleague->id, [
        'first_name' => 'Rekan', 'last_name' => 'Lama', 'email' => 'rekan@contoh.test',
        'position' => (string) $this->front->id, 'hotels' => [(string) $this->hotel->id],
    ])->assertSessionHasNoErrors();
    expect($colleague->refresh()->is_active)->toBeFalse()
        ->and($colleague->isSuperAdmin())->toBeFalse();
});

it('mengirim ulang tautan password, kecuali untuk staf nonaktif', function (): void {
    $imported = Staff::factory()->superAdmin()->withoutPassword()->create(['email' => 'lama@contoh.test']);
    $withPassword = Staff::factory()->create(['email' => 'rina@contoh.test', 'last_login_at' => '2026-11-20 09:30:00']);
    $inactive = Staff::factory()->inactive()->withoutPassword()->create();

    $this->actingAs($this->admin, 'staff')->get('/admin/staff/'.$imported->id.'/edit')
        ->assertOk()
        ->assertSee('Staf ini belum membuat password, jadi belum bisa masuk.')
        ->assertSee('Kirim email berisi tautan untuk membuat password ke')
        ->assertSee('60 menit dan hanya bisa dipakai satu kali.')
        ->assertSee('id="password-link"', false)
        // Akun hasil impor belum punya riwayat.
        ->assertSee('Belum ada perubahan yang tercatat untuk akun ini.');

    $this->actingAs($this->admin, 'staff')->post('/admin/staff/'.$imported->id.'/password-link')
        ->assertRedirect(route('admin.staff.edit', ['staff' => $imported->id]))
        ->assertSessionHas('status', 'Tautan untuk mengatur password dikirim ke lama@contoh.test.');
    Notification::assertSentTo($imported, StaffAccountCreated::class);

    // Tautan kedua dalam satu menit ditahan.
    $this->actingAs($this->admin, 'staff')->post('/admin/staff/'.$imported->id.'/password-link')
        ->assertSessionHas('warning', 'Tautan untuk staf ini baru saja dikirim. Tunggu satu menit sebelum mengirim lagi.');
    Notification::assertSentToTimes($imported, StaffAccountCreated::class, 1);

    // Staf yang sudah punya password menerima email atur password biasa.
    $this->actingAs($this->admin, 'staff')->get('/admin/staff/'.$withPassword->id.'/edit')
        ->assertSee('Staf ini sudah membuat password.')
        ->assertSee('Terakhir masuk 20 November 2026, 09:30.')
        ->assertSee('tautan untuk mengganti password');
    $this->actingAs($this->admin, 'staff')->post('/admin/staff/'.$withPassword->id.'/password-link')
        ->assertSessionHas('status', 'Tautan untuk mengatur password dikirim ke rina@contoh.test.');
    Notification::assertSentTo($withPassword, StaffResetPassword::class);
    Notification::assertNotSentTo($withPassword, StaffAccountCreated::class);

    // Staf nonaktif tidak bisa mengatur password.
    $this->actingAs($this->admin, 'staff')->get('/admin/staff/'.$inactive->id.'/edit')
        ->assertSee('Akun nonaktif tidak bisa mengatur password.')
        ->assertDontSee('id="password-link"', false);
    $this->actingAs($this->admin, 'staff')->post('/admin/staff/'.$inactive->id.'/password-link')
        ->assertSessionHas('error', 'Staf nonaktif tidak bisa mengatur password. Aktifkan dulu akunnya.');
    Notification::assertCount(2);

    expect(Activity::query()->inLog(StaffHistory::LOG)->where('event', 'password_link_sent')->orderBy('id')->pluck('subject_id')->all())
        ->toBe([$imported->id, $withPassword->id]);
});

it('mencatat pelaku yang diberikan, bukan staf yang sedang masuk', function (): void {
    $subject = Staff::factory()->create();
    $actor = Staff::factory()->create(['first_name' => 'Pelaku', 'last_name' => 'Asli']);
    $this->actingAs($this->admin, 'staff');

    app(StaffHistory::class)->record($subject, StaffEvent::Updated, $actor, ['Diaktifkan']);

    $entry = Activity::query()->inLog(StaffHistory::LOG)->sole();
    expect($entry->causer_id)->toBe($actor->id)
        ->and($entry->subject_id)->toBe($subject->id)
        ->and($entry->event)->toBe('updated')
        ->and($entry->getProperty('changes'))->toBe(['Diaktifkan']);
});

it('tidak mencatat tautan yang tidak terkirim', function (): void {
    $broker = Mockery::mock(PasswordBroker::class);
    $broker->shouldReceive('sendResetLink')->twice()->andReturn(Password::INVALID_USER);
    Password::shouldReceive('broker')->with('staff')->andReturn($broker);

    $response = $this->actingAs($this->admin, 'staff')->post('/admin/staff', [
        'first_name' => 'Rina', 'email' => 'rina@contoh.test', 'super_admin' => '1', 'is_active' => '1',
    ]);
    $rina = Staff::query()->where('email', 'rina@contoh.test')->sole();
    $response->assertRedirect(route('admin.staff.edit', ['staff' => $rina->id]))
        ->assertSessionHas('warning', 'Staf ditambahkan, tetapi tautan untuk membuat password belum terkirim. Kirim ulang dari halaman ini.');

    $this->actingAs($this->admin, 'staff')->post('/admin/staff/'.$rina->id.'/password-link')
        ->assertRedirect(route('admin.staff.edit', ['staff' => $rina->id]))
        ->assertSessionHas('error', 'Tautan tidak bisa dikirim ke staf ini.');

    expect(Activity::query()->inLog(StaffHistory::LOG)->pluck('description')->all())->toBe(['Akun staf dibuat']);
});

it('menjawab 404 untuk staf yang tidak ada atau sudah dihapus', function (): void {
    $deleted = Staff::factory()->create();
    $deleted->delete();

    foreach ([$deleted->id, 99999] as $id) {
        $this->actingAs($this->admin, 'staff')->get('/admin/staff/'.$id.'/edit')->assertNotFound();
        $this->actingAs($this->admin, 'staff')->put('/admin/staff/'.$id, ['first_name' => 'Coba', 'email' => 'coba@contoh.test', 'super_admin' => '1'])->assertNotFound();
        $this->actingAs($this->admin, 'staff')->post('/admin/staff/'.$id.'/password-link')->assertNotFound();
    }

    Notification::assertNothingSent();
});
