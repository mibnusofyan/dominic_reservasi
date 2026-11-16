<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Member\MemberSocialAccount;
use App\Http\Controllers\Member\GoogleLoginController;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function (): void {
    config([
        'tenancy.landing_hosts' => ['dominicgroups.test'],
        'services.google.client_id' => 'klien-uji',
        'services.google.client_secret' => 'rahasia-uji',
        'services.google.redirect' => 'http://dominicgroups.test/google/callback',
    ]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->base = 'http://satu.dominicgroups.test';
});

/**
 * Akun Google tiruan, seperti yang dikembalikan Socialite.
 *
 * @param  array<string, mixed>  $raw
 */
function googleUser(array $raw = []): SocialiteUser
{
    $raw += [
        'sub' => '100000000000000000001',
        'email' => 'budi@gmail.test',
        'email_verified' => true,
        'name' => 'Budi Santoso',
        'given_name' => 'Budi',
        'family_name' => 'Santoso',
        'picture' => 'https://lh3.googleusercontent.test/foto.jpg',
    ];

    return (new SocialiteUser)->setRaw($raw)->map([
        'id' => $raw['sub'],
        'name' => $raw['name'],
        'email' => $raw['email'],
        'avatar' => $raw['picture'],
    ]);
}

/**
 * Google kembali ke callback di situs grup, dengan situs asal yang tercatat di sesi.
 *
 * @param  array<string, mixed>  $session
 * @param  array<string, string>  $query
 */
function googleCallback(object $test, array $session = [], array $query = ['code' => 'kode-uji', 'state' => 'state-uji']): mixed
{
    return $test->withSession($session + [GoogleLoginController::RETURN_KEY => 'http://satu.dominicgroups.test'])
        ->get('http://dominicgroups.test/google/callback?'.http_build_query($query));
}

it('mengarahkan ke Google dengan callback di situs grup dan mencatat situs asal', function (): void {
    $response = $this->get($this->base.'/google/auth')->assertRedirect();
    $location = (string) $response->headers->get('Location');

    expect($location)->toStartWith('https://accounts.google.com/o/oauth2/auth')
        ->and($location)->toContain('redirect_uri='.urlencode('http://dominicgroups.test/google/callback'))
        ->and($location)->toContain('scope=openid+profile+email')
        ->and($location)->toContain('state=');

    $response->assertSessionHas(GoogleLoginController::RETURN_KEY, $this->base);
});

it('memasukkan member yang ID Google-nya sudah tertaut lalu kembali ke situs asal', function (): void {
    $member = Member::factory()->create(['email' => 'lain@example.test']);
    $member->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => '100000000000000000001']);
    Socialite::fake('google', googleUser());

    googleCallback($this)->assertRedirect($this->base);

    $this->assertAuthenticatedAs($member, 'member');
    expect(MemberSocialAccount::query()->count())->toBe(1);
});

it('menautkan akun Google ke member yang emailnya sama', function (): void {
    $member = Member::factory()->create(['email' => 'budi@gmail.test', 'password' => 'sandi-lama-123']);
    Socialite::fake('google', googleUser(['email' => 'Budi@Gmail.test']));

    googleCallback($this)->assertRedirect($this->base);

    $this->assertAuthenticatedAs($member, 'member');
    expect($member->socialAccounts()->pluck('provider_user_id')->all())->toBe(['100000000000000000001'])
        ->and(Hash::check('sandi-lama-123', (string) $member->refresh()->password))->toBeTrue();
});

it('menghapus password akun yang belum terverifikasi saat akun Google pemilik emailnya ditautkan', function (): void {
    $member = Member::factory()->create([
        'email' => 'budi@gmail.test', 'password' => 'sandi-orang-lain', 'legacy_password' => md5('lama'), 'email_verified_at' => null,
    ]);
    Socialite::fake('google', googleUser());

    googleCallback($this)->assertRedirect($this->base);

    $member->refresh();
    expect($member->password)->toBeNull()
        ->and($member->legacy_password)->toBeNull()
        ->and($member->hasVerifiedEmail())->toBeTrue();
});

it('membuat member baru yang emailnya langsung terverifikasi, tanpa password', function (): void {
    Socialite::fake('google', googleUser());

    googleCallback($this)->assertRedirect($this->base);

    $member = Member::query()->where('email', 'budi@gmail.test')->firstOrFail();

    expect($member->first_name)->toBe('Budi')
        ->and($member->last_name)->toBe('Santoso')
        ->and($member->avatar_url)->toBe('https://lh3.googleusercontent.test/foto.jpg')
        ->and($member->password)->toBeNull()
        ->and($member->hasVerifiedEmail())->toBeTrue()
        ->and($member->accepts_marketing)->toBeFalse()
        ->and($member->socialAccounts()->pluck('provider_user_id')->all())->toBe(['100000000000000000001']);

    $this->assertAuthenticatedAs($member, 'member');
    $this->get($this->base.'/')->assertDontSee('Email Anda belum diverifikasi.');
});

it('memakai nama lengkap atau email bila Google tidak memberi nama depan', function (): void {
    Socialite::fake('google', googleUser(['given_name' => null, 'family_name' => null, 'name' => 'Siti Aminah Rahma']));
    googleCallback($this);

    expect(Member::query()->where('email', 'budi@gmail.test')->firstOrFail()->only(['first_name', 'last_name']))
        ->toBe(['first_name' => 'Siti', 'last_name' => 'Aminah Rahma']);
});

it('menolak akun Google yang emailnya belum diverifikasi Google', function (): void {
    Member::factory()->create(['email' => 'budi@gmail.test']);
    Socialite::fake('google', googleUser(['email_verified' => false]));

    googleCallback($this)
        ->assertRedirect($this->base.'/login')
        ->assertSessionHas('google_error', 'Email akun Google Anda belum diverifikasi oleh Google. Pakai akun Google lain, atau daftar dengan email.');

    $this->assertGuest('member');
    expect(MemberSocialAccount::query()->count())->toBe(0);
});

it('menolak member yang sudah dihapus, lewat tautan maupun email', function (): void {
    $linked = Member::factory()->create(['email' => 'lain@example.test']);
    $linked->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => '100000000000000000001']);
    $linked->delete();
    Socialite::fake('google', googleUser());

    googleCallback($this)->assertSessionHas('google_error', 'Akun yang terhubung dengan akun Google ini tidak aktif. Hubungi hotel bila perlu bantuan.');

    Member::factory()->create(['email' => 'kedua@gmail.test'])->delete();
    Socialite::fake('google', googleUser(['sub' => '100000000000000000002', 'email' => 'kedua@gmail.test']));

    googleCallback($this)->assertSessionHas('google_error', 'Akun yang terhubung dengan akun Google ini tidak aktif. Hubungi hotel bila perlu bantuan.');

    $this->assertGuest('member');
});

it('memberi tahu bila login dibatalkan atau gagal di Google', function (): void {
    googleCallback($this, query: ['error' => 'access_denied'])
        ->assertRedirect($this->base.'/login')
        ->assertSessionHas('google_error', 'Masuk lewat Google dibatalkan.');

    Socialite::fake('google', fn () => throw new InvalidStateException);

    googleCallback($this)
        ->assertRedirect($this->base.'/login')
        ->assertSessionHas('google_error', 'Masuk lewat Google tidak berhasil. Coba lagi.');

    $this->assertGuest('member');
});

it('kembali ke halaman yang diminta sebelum masuk', function (): void {
    Socialite::fake('google', googleUser());

    googleCallback($this, ['url.intended' => $this->base.'/rooms'])->assertRedirect($this->base.'/rooms');
});

it('tidak mengalihkan ke situs di luar daftar domain', function (): void {
    Socialite::fake('google', googleUser());

    googleCallback($this, [GoogleLoginController::RETURN_KEY => 'https://jahat.example'])->assertRedirect('http://dominicgroups.test');
});

it('kembali ke situs grup bila situs asal tidak tercatat', function (): void {
    Socialite::fake('google', googleUser());

    $this->get('http://dominicgroups.test/google/callback?code=kode-uji&state=state-uji')->assertRedirect('http://dominicgroups.test');
    $this->assertAuthenticated('member');
});

it('menampilkan tombol Google hanya bila klien OAuth sudah diatur', function (): void {
    $this->get($this->base.'/login')->assertSee('href="'.$this->base.'/google/auth"', false)->assertSee('Masuk dengan Google');
    $this->get($this->base.'/register')->assertSee('href="'.$this->base.'/google/auth"', false);

    config(['services.google.client_id' => null]);

    $this->get($this->base.'/login')->assertDontSee('/google/auth');
});

it('mengalihkan alamat login Facebook situs lama ke halaman masuk', function (): void {
    $this->get('http://dominicgroups.test/facebook/auth')->assertStatus(301)->assertRedirect('http://dominicgroups.test/login');
    $this->get('http://dominicgroups.test/facebook/callback')->assertStatus(301)->assertRedirect('http://dominicgroups.test/login');
});
