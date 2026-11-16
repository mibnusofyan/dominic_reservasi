<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Staff\Staff;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->base = 'http://satu.dominicgroups.test';
});

it('menampilkan halaman masuk di situs hotel dan situs grup', function (): void {
    $this->get($this->base.'/login')
        ->assertOk()
        ->assertSee('action="'.$this->base.'/login"', false)
        ->assertSee('autocomplete="current-password"', false);

    $this->get('http://dominicgroups.test/login')->assertOk()->assertSee('name="email"', false);
});

it('memasukkan member dengan email dan password yang benar', function (): void {
    $member = Member::factory()->create(['email' => 'tamu@example.test', 'password' => 'rahasia-baru-123']);

    $this->post($this->base.'/login', ['email' => ' Tamu@Example.test ', 'password' => 'rahasia-baru-123'])
        ->assertRedirect($this->base);

    $this->assertAuthenticatedAs($member, 'member');
});

it('menerima password MD5 dari sistem lama lalu menggantinya dengan hash baru', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test', 'password' => null, 'legacy_password' => md5('sandi-lama')]);

    $this->post($this->base.'/login', ['email' => 'lama@example.test', 'password' => 'sandi-lama'])
        ->assertRedirect($this->base);

    $this->assertAuthenticatedAs($member, 'member');

    $member->refresh();
    expect($member->legacy_password)->toBeNull()
        ->and(Hash::check('sandi-lama', (string) $member->password))->toBeTrue();
});

it('menerima hash MD5 lama yang tertulis dengan huruf besar', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test', 'password' => null, 'legacy_password' => strtoupper(md5('sandi-lama'))]);

    $this->post($this->base.'/login', ['email' => 'lama@example.test', 'password' => 'sandi-lama']);

    $this->assertAuthenticatedAs($member, 'member');
});

it('tidak mengubah hash lama bila passwordnya salah', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test', 'password' => null, 'legacy_password' => md5('sandi-lama')]);

    $this->post($this->base.'/login', ['email' => 'lama@example.test', 'password' => 'bukan-ini'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('member');
    expect($member->refresh()->legacy_password)->toBe(md5('sandi-lama'))
        ->and($member->password)->toBeNull();
});

it('memakai pesan yang sama untuk password salah, email tidak dikenal, dan akun tanpa password', function (): void {
    Member::factory()->create(['email' => 'tamu@example.test', 'password' => 'rahasia-baru-123']);
    // Member yang selama ini hanya masuk lewat Google tidak punya password.
    Member::factory()->create(['email' => 'google@example.test', 'password' => null, 'legacy_password' => null]);

    foreach ([['tamu@example.test', 'salah'], ['tidak-ada@example.test', 'apa-saja'], ['google@example.test', 'apa-saja']] as [$email, $password]) {
        $this->post($this->base.'/login', ['email' => $email, 'password' => $password])
            ->assertSessionHasErrors(['email' => 'Email atau password salah.']);
    }

    $this->assertGuest('member');
});

it('menolak member yang sudah dihapus dengan pesan yang sama', function (): void {
    Member::factory()->create(['email' => 'tamu@example.test', 'password' => 'rahasia-baru-123'])->delete();

    $this->post($this->base.'/login', ['email' => 'tamu@example.test', 'password' => 'rahasia-baru-123'])
        ->assertSessionHasErrors(['email' => 'Email atau password salah.']);

    $this->assertGuest('member');
});

it('menampilkan pesan gagal dalam bahasa yang dipilih', function (): void {
    $this->withSession([SetLocale::SESSION_KEY => 'en'])
        ->post($this->base.'/login', ['email' => 'tidak-ada@example.test', 'password' => 'apa-saja'])
        ->assertSessionHasErrors(['email' => 'The email or password is incorrect.']);
});

it('menampilkan pesan validasi dalam bahasa Indonesia', function (): void {
    $this->post($this->base.'/login', ['email' => '', 'password' => 'apa-saja'])
        ->assertSessionHasErrors(['email' => 'Email wajib diisi.']);

    $this->post($this->base.'/login', ['email' => 'bukan-email', 'password' => 'apa-saja'])
        ->assertSessionHasErrors(['email' => 'Email harus berupa alamat email yang benar.']);
});

it('mengunci percobaan masuk setelah lima kali gagal', function (): void {
    Member::factory()->create(['email' => 'tamu@example.test', 'password' => 'rahasia-baru-123']);

    foreach (range(1, 5) as $attempt) {
        $this->post($this->base.'/login', ['email' => 'tamu@example.test', 'password' => 'salah']);
    }

    $this->post($this->base.'/login', ['email' => 'tamu@example.test', 'password' => 'rahasia-baru-123'])
        ->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 1 menit.']);

    $this->assertGuest('member');

    RateLimiter::clear('member-login|tamu@example.test|127.0.0.1');
});

it('tidak menerima akun staf sebagai member', function (): void {
    Staff::factory()->create(['email' => 'staf@example.test', 'password' => 'rahasia-staf-123']);

    $this->post($this->base.'/login', ['email' => 'staf@example.test', 'password' => 'rahasia-staf-123'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('member');
});

it('mengeluarkan member lewat tombol keluar', function (): void {
    $member = Member::factory()->create();

    $this->actingAs($member, 'member')->post($this->base.'/logout')->assertRedirect($this->base);

    $this->assertGuest('member');
});

it('mengarahkan member yang sudah masuk dari halaman masuk ke beranda', function (): void {
    $this->actingAs(Member::factory()->create(), 'member')
        ->get($this->base.'/login')
        ->assertRedirect($this->base);
});

it('menampilkan tautan masuk untuk tamu, lalu nama dan tombol keluar untuk member', function (): void {
    $this->get($this->base.'/')
        ->assertSee('href="'.$this->base.'/login"', false)
        ->assertDontSee('action="'.$this->base.'/logout"', false);

    $member = Member::factory()->create(['first_name' => 'Budi', 'last_name' => 'Santoso']);

    $this->actingAs($member, 'member')->get($this->base.'/')
        ->assertSee('Budi Santoso')
        ->assertSee('action="'.$this->base.'/logout"', false)
        ->assertDontSee('href="'.$this->base.'/login"', false);
});

it('mengalihkan alamat masuk dan keluar situs lama', function (): void {
    $this->get($this->base.'/login-member')->assertStatus(301)->assertRedirect($this->base.'/login');
    $this->get('http://dominicgroups.test/login-member')->assertStatus(301)->assertRedirect('http://dominicgroups.test/login');
    $this->get($this->base.'/logout-member')->assertStatus(301)->assertRedirect($this->base);
});
