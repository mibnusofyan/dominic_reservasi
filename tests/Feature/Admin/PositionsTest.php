<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use App\Http\Admin\Controllers\PositionController;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $this->admin = Staff::factory()->superAdmin()->create();
});

it('menampilkan posisi beserta hak dan jumlah stafnya', function (): void {
    Permissions::ensure(['bookings.manage', 'reviews.manage']);
    $front = Role::findOrCreate('Resepsionis', 'staff');
    $front->syncPermissions(['reviews.manage', 'bookings.manage']);
    $intern = Role::findOrCreate('Magang', 'staff');
    Staff::factory()->create()->assignRole($front);
    Staff::factory()->inactive()->create()->assignRole($front);
    $deleted = Staff::factory()->create();
    $deleted->assignRole($front);
    $deleted->delete();

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/positions')
        ->assertOk()
        ->assertSee('<title>Posisi — Panel Admin</title>', false)
        ->assertSeeInOrder(['Magang</a>', 'Resepsionis</a>'], false)
        ->assertDontSee(Staff::SUPER_ADMIN)
        ->getContent();

    // Hak tampil dalam urutan menu; staf nonaktif ikut terhitung, staf yang sudah dihapus tidak.
    $row = fn (Role $role): string => Str::before(Str::after($html, 'id="posisi-'.$role->id.'"'), '</tr>');
    expect($row($front))->toContain('Booking, Ulasan')->toContain('>2</td>')
        ->and($row($intern))->toContain('Tanpa hak')->toContain('>0</td>');
});

it('menambahkan posisi dan membuat hak modul yang belum ada', function (): void {
    expect(Permission::query()->where('name', 'reviews.manage')->exists())->toBeFalse();

    // Hak yang terkirim dua kali disimpan sekali.
    $response = $this->actingAs($this->admin, 'staff')->post('/admin/positions', [
        'name' => 'Resepsionis', 'permissions' => ['reviews.manage', 'bookings.manage', 'reviews.manage'],
    ]);

    $role = Role::findByName('Resepsionis', 'staff');
    $response->assertRedirect(route('admin.positions.edit', ['position' => $role->id]))
        ->assertSessionHas('status', 'Posisi Resepsionis ditambahkan.');
    expect($role->permissions->pluck('name')->all())->toEqualCanonicalizing(['bookings.manage', 'reviews.manage'])
        ->and(Permission::query()->where('name', 'reviews.manage')->sole()->guard_name)->toBe('staff');

    // Staf dengan posisi baru langsung bisa membuka modulnya, dan hanya itu.
    $staff = Staff::factory()->create();
    $staff->assignRole($role);
    $staff->hotels()->attach($this->hotel);
    $this->actingAs($staff, 'staff')->get('/admin/reviews')->assertOk();
    $this->actingAs($staff, 'staff')->get('/admin/members')->assertForbidden();

    // Posisi tanpa hak juga boleh dibuat.
    $this->actingAs($this->admin, 'staff')->post('/admin/positions', ['name' => 'Magang'])->assertSessionHasNoErrors();
    expect(Role::findByName('Magang', 'staff')->permissions)->toBeEmpty();
});

it('mengubah nama dan hak posisi, yang langsung berlaku bagi stafnya', function (): void {
    Permissions::ensure(['bookings.manage', 'members.manage']);
    $front = Role::findOrCreate('resepsionis', 'staff');
    $front->syncPermissions(['bookings.manage']);
    $staff = Staff::factory()->create(['first_name' => 'Rina', 'last_name' => 'Wati']);
    $staff->assignRole($front);
    $staff->hotels()->attach($this->hotel);
    $this->actingAs($staff, 'staff')->get('/admin/bookings')->assertOk();

    $this->actingAs($this->admin, 'staff')->get('/admin/positions/'.$front->id.'/edit')
        ->assertOk()
        ->assertSee('<title>Posisi resepsionis — Panel Admin</title>', false)
        ->assertSee('name="permissions[]" value="bookings.manage" checked', false)
        ->assertDontSee('name="permissions[]" value="members.manage" checked', false)
        ->assertSee('Rina Wati</a>', false);

    $this->actingAs($this->admin, 'staff')->put('/admin/positions/'.$front->id, ['name' => 'Resepsionis', 'permissions' => ['members.manage']])
        ->assertRedirect(route('admin.positions.edit', ['position' => $front->id]))
        ->assertSessionHas('status', 'Posisi disimpan.');
    expect($front->refresh()->name)->toBe('Resepsionis')
        ->and($front->permissions->pluck('name')->all())->toBe(['members.manage'])
        ->and($staff->refresh()->getRoleNames()->all())->toBe(['Resepsionis']);

    $this->actingAs($staff, 'staff')->get('/admin/bookings')->assertForbidden();
    $this->actingAs($staff, 'staff')->get('/admin/members')->assertOk();

    // Tanpa hak sama sekali, staf hanya bisa membuka dashboard.
    $this->actingAs($this->admin, 'staff')->put('/admin/positions/'.$front->id, ['name' => 'Resepsionis'])->assertSessionHasNoErrors();
    expect($front->refresh()->permissions)->toBeEmpty();
    $this->actingAs($staff, 'staff')->get('/admin/members')->assertForbidden();
    $this->actingAs($staff, 'staff')->get('/admin')->assertOk();
});

it('menolak isian posisi yang tidak sah', function (): void {
    Role::findOrCreate('Resepsionis', 'staff');

    foreach ([
        [['name' => ''], 'name', 'Nama posisi wajib diisi.'],
        [['name' => str_repeat('a', 51)], 'name', 'Nama posisi paling banyak 50 karakter.'],
        [['name' => 'resepsionis'], 'name', 'Nama posisi ini sudah dipakai.'],
        [['name' => Staff::SUPER_ADMIN], 'name', 'Nama posisi ini sudah dipakai.'],
        [['permissions' => 'bookings.manage'], 'permissions', 'Hak harus berupa daftar pilihan.'],
        [['permissions' => ['staff.manage']], 'permissions.0', 'Hak yang dipilih tidak tersedia.'],
    ] as [$overrides, $field, $message]) {
        $this->actingAs($this->admin, 'staff')->post('/admin/positions', $overrides + ['name' => 'Pemasaran', 'permissions' => ['bookings.manage']])
            ->assertSessionHasErrors([$field => $message]);
    }

    expect(Role::query()->orderBy('name')->pluck('name')->all())->toBe(['Resepsionis', Staff::SUPER_ADMIN])
        ->and(Permission::query()->count())->toBe(0);

    // Saat mengubah, nama posisi lain ditolak, tetapi nama posisi itu sendiri boleh tetap.
    $sales = Role::findOrCreate('Pemasaran', 'staff');
    $this->actingAs($this->admin, 'staff')->put('/admin/positions/'.$sales->id, ['name' => 'Resepsionis'])
        ->assertSessionHasErrors(['name' => 'Nama posisi ini sudah dipakai.']);
    $this->actingAs($this->admin, 'staff')->put('/admin/positions/'.$sales->id, ['name' => 'Pemasaran'])->assertSessionHasNoErrors();

    // Role bernama sama untuk guard lain tidak menghalangi.
    Role::query()->create(['name' => 'Tamu VIP', 'guard_name' => 'member']);
    $this->actingAs($this->admin, 'staff')->post('/admin/positions', ['name' => 'Tamu VIP'])->assertSessionHasNoErrors();
    expect(Role::query()->where('name', 'Tamu VIP')->pluck('guard_name')->sort()->values()->all())->toBe(['member', 'staff']);
});

it('menghapus posisi hanya bila tidak dipakai staf', function (): void {
    $intern = Role::findOrCreate('Magang', 'staff');
    $front = Role::findOrCreate('Resepsionis', 'staff');
    Staff::factory()->inactive()->create(['first_name' => 'Andi', 'last_name' => 'Keluar'])->assignRole($front);
    // Staf yang sudah dihapus tidak menghalangi.
    $left = Staff::factory()->create();
    $left->assignRole($intern);
    $left->delete();

    $this->actingAs($this->admin, 'staff')->get('/admin/positions/'.$front->id.'/edit')
        ->assertOk()
        ->assertSeeInOrder(['Staf dengan posisi ini', 'Andi Keluar', 'Nonaktif'])
        ->assertSee('Posisi yang masih dipakai staf tidak bisa dihapus.')
        ->assertDontSee('id="position-delete"', false);
    $this->actingAs($this->admin, 'staff')->delete('/admin/positions/'.$front->id)
        ->assertRedirect(route('admin.positions.edit', ['position' => $front->id]))
        ->assertSessionHas('error', 'Posisi Resepsionis masih dipakai 1 staf. Pindahkan stafnya ke posisi lain dulu.');
    expect(Role::query()->whereKey($front->id)->exists())->toBeTrue();

    $this->actingAs($this->admin, 'staff')->get('/admin/positions/'.$intern->id.'/edit')
        ->assertOk()
        ->assertSee('Belum ada staf dengan posisi ini.')
        ->assertSee('id="position-delete"', false);
    $this->actingAs($this->admin, 'staff')->delete('/admin/positions/'.$intern->id)
        ->assertRedirect(route('admin.positions.index'))
        ->assertSessionHas('status', 'Posisi Magang dihapus.');
    expect(Role::query()->whereKey($intern->id)->exists())->toBeFalse();
});

it('tidak membuka super admin atau role guard lain sebagai posisi', function (): void {
    $superAdmin = Role::findByName(Staff::SUPER_ADMIN, 'staff');
    $memberRole = Role::query()->create(['name' => 'tamu-istimewa', 'guard_name' => 'member']);

    foreach ([$superAdmin->id, $memberRole->id, 99999] as $id) {
        $this->actingAs($this->admin, 'staff')->get('/admin/positions/'.$id.'/edit')->assertNotFound();
        $this->actingAs($this->admin, 'staff')->put('/admin/positions/'.$id, ['name' => 'Coba'])->assertNotFound();
        $this->actingAs($this->admin, 'staff')->delete('/admin/positions/'.$id)->assertNotFound();
    }

    expect(Role::query()->whereKey([$superAdmin->id, $memberRole->id])->pluck('name')->sort()->values()->all())
        ->toBe([Staff::SUPER_ADMIN, 'tamu-istimewa']);
});

it('mencatat penambahan, perubahan hak, dan penghapusan posisi di jejaknya', function (): void {
    $this->actingAs($this->admin, 'staff')->post('/admin/positions', ['name' => 'Resepsionis', 'permissions' => ['reviews.manage', 'bookings.manage']])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->admin, 'staff')->post('/admin/positions', ['name' => 'Magang'])->assertSessionHasNoErrors();
    $front = Role::findByName('Resepsionis', 'staff');
    $intern = Role::findByName('Magang', 'staff');
    $changed = ['name' => 'Front Office', 'permissions' => ['bookings.manage', 'members.manage', 'gallery.manage']];
    // Hak di luar daftar modul, misalnya dari data lama, tetap tercatat saat dicabut.
    Permission::findOrCreate('staff.manage', 'staff');
    $front->givePermissionTo('staff.manage');

    $this->actingAs($this->admin, 'staff')->put('/admin/positions/'.$front->id, $changed)->assertSessionHasNoErrors();
    $this->actingAs($this->admin, 'staff')->put('/admin/positions/'.$front->id, $changed)->assertSessionHasNoErrors();
    $this->actingAs($this->admin, 'staff')->delete('/admin/positions/'.$intern->id)->assertRedirect(route('admin.positions.index'));

    $entries = Activity::query()->inLog(PositionController::LOG)->orderBy('id')->get()
        ->map(fn (Activity $entry): array => [$entry->event, $entry->description, $entry->getProperty('label'), $entry->getProperty('changes'), $entry->causer_id])
        ->all();
    expect($entries)->toBe([
        ['created', 'Posisi ditambahkan', 'Resepsionis', ['Hak: Booking, Ulasan'], $this->admin->id],
        ['created', 'Posisi ditambahkan', 'Magang', ['Tanpa hak'], $this->admin->id],
        ['updated', 'Posisi diubah', 'Front Office', ['Nama: Resepsionis → Front Office', 'Hak ditambah: Member, Galeri', 'Hak dicabut: Ulasan, staff.manage'], $this->admin->id],
        ['deleted', 'Posisi dihapus', 'Magang', null, $this->admin->id],
    ]);

    $this->actingAs($this->admin, 'staff')->get('/admin/positions/'.$front->id.'/edit')->assertOk()
        ->assertSeeInOrder(['Riwayat perubahan', 'Posisi diubah', 'Hak ditambah: Member, Galeri', 'Hak dicabut: Ulasan, staff.manage', 'Posisi ditambahkan', 'Hak: Booking, Ulasan']);

    // Posisi yang belum pernah diubah lewat panel belum punya riwayat, dan riwayat posisi lain tidak ikut tampil.
    $imported = Role::findOrCreate('Kasir', 'staff');
    $this->actingAs($this->admin, 'staff')->get('/admin/positions/'.$imported->id.'/edit')->assertOk()
        ->assertSee('Belum ada perubahan yang tercatat untuk posisi ini.')
        ->assertDontSee('Posisi ditambahkan');
});

it('menawarkan tepat hak modul yang diperiksa route admin', function (): void {
    $abilities = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn (RoutingRoute $route): array => $route->gatherMiddleware())
        ->filter(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'can:'))
        ->map(fn (string $middleware): string => Str::after($middleware, 'can:'))
        ->unique()
        ->values()
        ->all();

    // Sisanya gate khusus super admin, yang memang tidak bisa diberikan lewat posisi.
    expect($abilities)->toEqualCanonicalizing([...array_keys(Permissions::MODULES), 'loyalty-tiers.manage', 'access.manage', 'hotel-settings.manage', 'payment-settings.manage', 'activity-log.view']);
});
