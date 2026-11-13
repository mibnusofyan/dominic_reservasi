<?php

declare(strict_types=1);

use App\Domain\Member\Member;
use App\Domain\Staff\Staff;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
});

it('mengarahkan tamu dari panel admin ke halaman login', function (): void {
    $this->get('/admin')->assertRedirect(route('admin.login'));
});

it('menampilkan halaman login', function (): void {
    $this->get('/admin/login')->assertOk()->assertSee('Masuk dengan akun staf Anda');
});

it('memasukkan staf dengan email dan password yang benar', function (): void {
    $staff = Staff::factory()->create(['email' => 'rina@example.com', 'password' => 'rahasia-benar']);

    $this->post('/admin/login', ['email' => 'Rina@Example.com ', 'password' => 'rahasia-benar'])
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($staff, 'staff');
    expect($staff->refresh()->last_login_at)->not->toBeNull();
});

it('menolak password yang salah dengan pesan umum', function (): void {
    Staff::factory()->create(['email' => 'rina@example.com', 'password' => 'rahasia-benar']);

    $this->post('/admin/login', ['email' => 'rina@example.com', 'password' => 'salah'])
        ->assertSessionHasErrors(['email' => 'Email atau password salah.']);

    $this->assertGuest('staff');
});

it('menolak staf yang nonaktif dengan pesan yang sama', function (): void {
    Staff::factory()->inactive()->create(['email' => 'rina@example.com', 'password' => 'rahasia-benar']);

    $this->post('/admin/login', ['email' => 'rina@example.com', 'password' => 'rahasia-benar'])
        ->assertSessionHasErrors(['email' => 'Email atau password salah.']);

    $this->assertGuest('staff');
});

it('menolak staf yang belum punya password', function (): void {
    Staff::factory()->withoutPassword()->create(['email' => 'rina@example.com']);

    $this->post('/admin/login', ['email' => 'rina@example.com', 'password' => ''])
        ->assertSessionHasErrors('password');
    $this->post('/admin/login', ['email' => 'rina@example.com', 'password' => 'apa-saja'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('staff');
});

it('mengunci login setelah lima percobaan gagal', function (): void {
    Staff::factory()->create(['email' => 'rina@example.com', 'password' => 'rahasia-benar']);

    foreach (range(1, 5) as $attempt) {
        $this->post('/admin/login', ['email' => 'rina@example.com', 'password' => 'salah']);
    }

    $this->post('/admin/login', ['email' => 'rina@example.com', 'password' => 'rahasia-benar'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('staff');

    RateLimiter::clear('staff-login|rina@example.com|127.0.0.1');
});

it('tidak menganggap member sebagai staf', function (): void {
    $member = Member::factory()->create(['email' => 'tamu@example.com', 'password' => 'rahasia-benar']);

    // Login sebagai member tidak membuka panel admin.
    $this->actingAs($member, 'member')->get('/admin')->assertRedirect(route('admin.login'));

    // Kredensial member tidak diterima di login staf.
    $this->post('/admin/login', ['email' => 'tamu@example.com', 'password' => 'rahasia-benar'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('staff');
});

it('mengeluarkan staf yang dinonaktifkan saat masih login', function (): void {
    $staff = Staff::factory()->create();

    $this->actingAs($staff, 'staff')->get('/admin')->assertOk();

    $staff->update(['is_active' => false]);

    $this->get('/admin')->assertRedirect(route('admin.login'));
    $this->assertGuest('staff');
});

it('mengeluarkan staf lewat tombol keluar', function (): void {
    $this->actingAs(Staff::factory()->create(), 'staff')
        ->post('/admin/logout')
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('staff');
});

it('mengarahkan staf yang sudah login dari halaman login ke dashboard', function (): void {
    $this->actingAs(Staff::factory()->create(), 'staff')
        ->get('/admin/login')
        ->assertRedirect(route('admin.dashboard'));
});
