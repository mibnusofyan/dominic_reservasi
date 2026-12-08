<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
});

it('memakai hotel pertama yang ditugaskan sebagai hotel aktif', function (): void {
    Hotel::factory()->create(['name' => 'Hotel Lain']);
    $assigned = Hotel::factory()->create(['name' => 'Hotel Tugas']);

    $staff = Staff::factory()->create();
    $staff->hotels()->attach($assigned);

    $this->actingAs($staff, 'staff')->get('/admin')
        ->assertOk()
        ->assertSee('Hotel Tugas')
        ->assertDontSee('Hotel Lain');
});

it('mengganti hotel aktif ke hotel lain yang ditugaskan', function (): void {
    $first = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $second = Hotel::factory()->create(['name' => 'Hotel Dua']);

    $staff = Staff::factory()->create();
    $staff->hotels()->attach([$first->id, $second->id]);

    $this->actingAs($staff, 'staff')
        ->put('/admin/active-hotel', ['hotel_id' => $second->id])
        ->assertRedirect(route('admin.dashboard'));

    $this->get('/admin')->assertSee('Anda sedang mengelola')->assertSeeInOrder(['mengelola', 'Hotel Dua']);
});

it('menolak penggantian ke hotel yang tidak ditugaskan', function (): void {
    $assigned = Hotel::factory()->create(['name' => 'Hotel Tugas']);
    $other = Hotel::factory()->create(['name' => 'Hotel Lain']);

    $staff = Staff::factory()->create();
    $staff->hotels()->attach($assigned);

    $this->actingAs($staff, 'staff')
        ->put('/admin/active-hotel', ['hotel_id' => $other->id])
        ->assertForbidden();

    $this->get('/admin')->assertSeeInOrder(['mengelola', 'Hotel Tugas']);
});

it('membolehkan super admin membuka semua hotel, juga hotel nonaktif', function (): void {
    $closed = Hotel::factory()->inactive()->create(['name' => 'Hotel Tutup']);
    Hotel::factory()->create(['name' => 'Hotel Satu']);
    $second = Hotel::factory()->create(['name' => 'Hotel Dua']);

    $admin = Staff::factory()->superAdmin()->create();

    // Hotel aktif lebih dulu, jadi hotel aktif pertama yang dibuka bila belum memilih.
    $this->actingAs($admin, 'staff')->get('/admin')
        ->assertSeeInOrder(['>Hotel Satu</option>', '>Hotel Dua</option>', '>Hotel Tutup (nonaktif)</option>'], false)
        ->assertSeeInOrder(['mengelola', 'Hotel Satu'])
        ->assertDontSee('situsnya belum bisa dibuka tamu');

    $this->actingAs($admin, 'staff')
        ->put('/admin/active-hotel', ['hotel_id' => $second->id])
        ->assertRedirect(route('admin.dashboard'));
    $this->get('/admin')->assertSeeInOrder(['mengelola', 'Hotel Dua']);

    // Hotel nonaktif, misalnya hotel baru yang masih disiapkan, ditandai di setiap halaman.
    $this->actingAs($admin, 'staff')->put('/admin/active-hotel', ['hotel_id' => $closed->id])->assertRedirect(route('admin.dashboard'));
    $this->get('/admin')
        ->assertSee('Hotel Tutup nonaktif: situsnya belum bisa dibuka tamu. Aktifkan di menu Hotel setelah siap.')
        ->assertSeeInOrder(['mengelola', 'Hotel Tutup']);
});

it('tidak membuka hotel nonaktif bagi staf yang ditugaskan ke sana', function (): void {
    $closed = Hotel::factory()->inactive()->create(['name' => 'Hotel Tutup']);
    $open = Hotel::factory()->create(['name' => 'Hotel Buka']);

    $staff = Staff::factory()->create();
    $staff->hotels()->attach([$closed->id, $open->id]);

    $this->actingAs($staff, 'staff')->get('/admin')
        ->assertSeeInOrder(['mengelola', 'Hotel Buka'])
        ->assertDontSee('Hotel Tutup');
    $this->actingAs($staff, 'staff')->put('/admin/active-hotel', ['hotel_id' => $closed->id])->assertForbidden();

    // Bila hotel satu-satunya dinonaktifkan, staf tidak punya hotel aktif lagi.
    $open->update(['is_active' => false]);
    $this->actingAs($staff, 'staff')->get('/admin')->assertSee('belum ditugaskan ke hotel mana pun');
});

it('memberi tahu staf yang belum ditugaskan ke hotel mana pun', function (): void {
    Hotel::factory()->create();

    $this->actingAs(Staff::factory()->create(), 'staff')->get('/admin')
        ->assertOk()
        ->assertSee('belum ditugaskan ke hotel mana pun');
});

it('menampilkan logo hotel aktif di atas menu samping, atau huruf awal namanya bila hotel belum punya logo', function (): void {
    Storage::fake('public');
    $withLogo = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $withLogo->addMedia(UploadedFile::fake()->image('logo-satu.png', 300, 120))->toMediaCollection(Hotel::LOGO);
    $withoutLogo = Hotel::factory()->create(['name' => 'Wisma Dua']);

    $staff = Staff::factory()->create();
    $staff->hotels()->attach([$withLogo->id, $withoutLogo->id]);
    $sidebar = fn (): string => Str::before(Str::after($this->actingAs($staff, 'staff')->get('/admin')->assertOk()->getContent(), '<aside'), '</aside>');

    expect($sidebar())->toContain('<img src="/storage/')->toContain('/logo-satu')->not->toContain('aria-hidden="true">H</span>');

    $this->actingAs($staff, 'staff')->put('/admin/active-hotel', ['hotel_id' => $withoutLogo->id])->assertRedirect(route('admin.dashboard'));

    expect($sidebar())->not->toContain('<img')->toContain('aria-hidden="true">W</span>');
});
