<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Country;
use App\Domain\Member\Member;
use App\Http\Middleware\SetLocale;
use App\Notifications\MemberAlreadyRegistered;
use App\Notifications\MemberVerifyEmail;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

const SITEVERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

beforeEach(function (): void {
    config([
        'tenancy.landing_hosts' => ['dominicgroups.test'],
        'services.turnstile.site_key' => 'kunci-situs-uji',
        'services.turnstile.secret_key' => 'kunci-rahasia-uji',
    ]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->base = 'http://satu.dominicgroups.test';
    $this->indonesia = Country::query()->create(['iso2' => 'ID', 'iso3' => 'IDN', 'name' => 'Indonesia', 'phone_code' => '62']);
    Country::query()->create(['iso2' => 'MY', 'iso3' => 'MYS', 'name' => 'Malaysia', 'phone_code' => '60']);

    // Jawaban Cloudflare bisa diganti per tes lewat $this->turnstile. Http::fake() yang dipanggil lagi tidak
    // menggantikan stub ini, karena stub yang didaftarkan lebih dulu yang dipakai.
    $this->turnstile = fn () => Http::response(['success' => true]);
    Http::fake([SITEVERIFY => fn () => ($this->turnstile)()]);
    Notification::fake();
});

/**
 * Isian formulir pendaftaran yang benar.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registration(array $overrides = []): array
{
    return $overrides + [
        'first_name' => 'Budi',
        'last_name' => 'Santoso',
        'email' => 'budi@example.test',
        'phone' => '0812 3456 7890',
        'country_id' => Country::query()->where('iso2', 'ID')->value('id'),
        'password' => 'sandi-rahasia-1',
        'password_confirmation' => 'sandi-rahasia-1',
        'privacy' => '1',
        'cf-turnstile-response' => 'XXXX.DUMMY.TOKEN.XXXX',
    ];
}

/**
 * Mendaftar lalu mengambil tautan verifikasi dari email yang terkirim.
 */
function registerAndGetVerificationUrl(object $test, string $email = 'budi@example.test'): string
{
    $test->post($test->base.'/register', registration(['email' => $email]));

    $url = null;
    Notification::assertSentTo(Member::query()->where('email', $email)->firstOrFail(), MemberVerifyEmail::class, function (MemberVerifyEmail $notification) use (&$url): bool {
        $url = $notification->url;

        return true;
    });

    return (string) $url;
}

it('menampilkan formulir dengan Turnstile dan Indonesia sebagai negara bawaan', function (): void {
    $this->get($this->base.'/register')
        ->assertOk()
        ->assertSee('<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>', false)
        ->assertSee('data-sitekey="kunci-situs-uji"', false)
        ->assertSee('<option value="'.$this->indonesia->id.'" selected>Indonesia</option>', false)
        ->assertSee('href="'.$this->base.'/privacy-policy"', false);
});

it('membuat akun baru yang belum terverifikasi dan mengirim tautan verifikasi', function (): void {
    $this->post($this->base.'/register', registration(['email' => ' Budi@Example.TEST ', 'accepts_marketing' => '1']))
        ->assertRedirect($this->base.'/register/check-email')
        ->assertSessionHas('registered_email', 'budi@example.test');

    $member = Member::query()->where('email', 'budi@example.test')->firstOrFail();

    expect($member->first_name)->toBe('Budi')
        ->and($member->country_id)->toBe($this->indonesia->id)
        ->and($member->phone)->toBe('0812 3456 7890')
        ->and(Hash::check('sandi-rahasia-1', (string) $member->password))->toBeTrue()
        ->and($member->email_verified_at)->toBeNull()
        ->and($member->accepts_marketing)->toBeTrue()
        ->and($member->joined_at?->toDateString())->toBe(today()->toDateString());

    // Member tidak langsung masuk, supaya jawaban untuk email baru dan email terdaftar sama.
    $this->assertGuest('member');

    Notification::assertSentTo($member, MemberVerifyEmail::class, fn (MemberVerifyEmail $notification): bool => str_starts_with($notification->url, $this->base.'/email/verify/'.$member->id.'/')
        && str_contains($notification->url, 'signature=')
        && $notification->locale === 'id');

    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === SITEVERIFY
        && $request['secret'] === 'kunci-rahasia-uji'
        && $request['response'] === 'XXXX.DUMMY.TOKEN.XXXX');

    $this->get($this->base.'/register/check-email')->assertOk()->assertSee('budi@example.test');
});

it('tidak berlangganan email promosi tanpa centang', function (): void {
    $this->post($this->base.'/register', registration());

    expect(Member::query()->where('email', 'budi@example.test')->firstOrFail()->accepts_marketing)->toBeFalse();
});

it('memberi jawaban yang sama untuk email terdaftar dan memberi tahu pemiliknya lewat email', function (): void {
    $member = Member::factory()->create(['email' => 'budi@example.test', 'password' => 'sandi-lama-123']);

    $this->post($this->base.'/register', registration())
        ->assertRedirect($this->base.'/register/check-email')
        ->assertSessionHas('registered_email', 'budi@example.test');

    expect(Member::query()->where('email', 'budi@example.test')->count())->toBe(1)
        ->and(Hash::check('sandi-lama-123', (string) $member->refresh()->password))->toBeTrue();

    Notification::assertSentTo($member, MemberAlreadyRegistered::class, fn (MemberAlreadyRegistered $notification): bool => $notification->loginUrl === $this->base.'/login'
        && $notification->resetUrl === $this->base.'/forgot-password');
    Notification::assertNotSentTo($member, MemberVerifyEmail::class);
});

it('mengirim ulang tautan verifikasi untuk email terdaftar yang belum terverifikasi tanpa mengganti password', function (): void {
    $member = Member::factory()->create(['email' => 'budi@example.test', 'password' => 'sandi-lama-123', 'email_verified_at' => null]);

    $this->post($this->base.'/register', registration())->assertRedirect($this->base.'/register/check-email');

    expect(Hash::check('sandi-lama-123', (string) $member->refresh()->password))->toBeTrue();
    Notification::assertSentTo($member, MemberVerifyEmail::class);
});

it('tidak mengirim apa pun untuk email milik akun yang sudah dihapus', function (): void {
    Member::factory()->create(['email' => 'budi@example.test'])->delete();

    $this->post($this->base.'/register', registration())->assertRedirect($this->base.'/register/check-email');

    expect(Member::query()->withTrashed()->where('email', 'budi@example.test')->count())->toBe(1);
    Notification::assertNothingSent();
});

it('menolak pendaftaran bila Turnstile tidak lolos', function (): void {
    $this->turnstile = fn () => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']]);

    $this->post($this->base.'/register', registration())
        ->assertSessionHasErrors(['cf-turnstile-response' => 'Pemeriksaan keamanan gagal. Muat ulang halaman, lalu coba lagi.']);

    expect(Member::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('tidak memanggil Cloudflare bila isian lain belum benar', function (): void {
    $this->post($this->base.'/register', registration(['email' => 'bukan-email']))->assertSessionHasErrors('email');

    Http::assertNothingSent();
});

it('menolak pendaftaran bila token Turnstile tidak ada', function (): void {
    $payload = registration();
    unset($payload['cf-turnstile-response']);

    $this->post($this->base.'/register', $payload)
        ->assertSessionHasErrors(['cf-turnstile-response' => 'Pemeriksaan keamanan gagal. Muat ulang halaman, lalu coba lagi.']);
});

it('menunda pendaftaran bila Cloudflare tidak bisa dihubungi atau kunci rahasia belum diatur', function (): void {
    $unavailable = 'Pemeriksaan keamanan sedang tidak bisa dilakukan. Coba lagi beberapa saat lagi.';

    $this->turnstile = fn () => throw new ConnectionException('Waktu habis');
    $this->post($this->base.'/register', registration())->assertSessionHasErrors(['cf-turnstile-response' => $unavailable]);

    $this->turnstile = fn () => Http::response([], 503);
    $this->post($this->base.'/register', registration())->assertSessionHasErrors(['cf-turnstile-response' => $unavailable]);

    config(['services.turnstile.secret_key' => null]);
    $this->post($this->base.'/register', registration())->assertSessionHasErrors(['cf-turnstile-response' => $unavailable]);

    expect(Member::query()->count())->toBe(0);
});

it('memeriksa isian formulir dengan pesan berbahasa Indonesia', function (): void {
    $this->post($this->base.'/register', registration(['password' => 'pendek', 'password_confirmation' => 'pendek']))
        ->assertSessionHasErrors(['password' => 'Password paling sedikit 8 karakter.']);

    $this->post($this->base.'/register', registration(['password_confirmation' => 'lain-lagi-123']))
        ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak cocok.']);

    $this->post($this->base.'/register', registration(['privacy' => null]))
        ->assertSessionHasErrors(['privacy' => 'Centang persetujuan kebijakan privasi untuk mendaftar.']);

    $this->post($this->base.'/register', registration(['phone' => 'telepon saya']))
        ->assertSessionHasErrors(['phone' => 'Format nomor telepon tidak benar.']);

    $this->post($this->base.'/register', registration(['country_id' => 999999]))
        ->assertSessionHasErrors(['country_id' => 'Negara yang dipilih tidak tersedia.']);

    $this->post($this->base.'/register', registration(['first_name' => '   ']))
        ->assertSessionHasErrors(['first_name' => 'Nama depan wajib diisi.']);

    expect(Member::query()->count())->toBe(0);
});

it('menerima nomor telepon dengan kode negara atau kode wilayah dalam kurung', function (): void {
    $this->post($this->base.'/register', registration(['email' => 'a@example.test', 'phone' => '+62 812-3456-7890']))->assertSessionHasNoErrors();
    $this->post($this->base.'/register', registration(['email' => 'b@example.test', 'phone' => '(0281) 6574888']))->assertSessionHasNoErrors();
    $this->post($this->base.'/register', registration(['email' => 'c@example.test', 'phone' => '']))->assertSessionHasNoErrors();

    expect(Member::query()->where('email', 'c@example.test')->value('phone'))->toBeNull();
});

it('memverifikasi email lewat tautan lalu mengarahkan ke halaman masuk', function (): void {
    $url = registerAndGetVerificationUrl($this);

    $this->get($url)
        ->assertRedirect($this->base.'/login')
        ->assertSessionHas('verification_status', 'Email Anda sudah terverifikasi. Silakan masuk.');

    expect(Member::query()->where('email', 'budi@example.test')->firstOrFail()->hasVerifiedEmail())->toBeTrue();
    $this->assertGuest('member');
});

it('mengarahkan member yang sedang masuk ke beranda setelah verifikasi', function (): void {
    $url = registerAndGetVerificationUrl($this);
    $member = Member::query()->where('email', 'budi@example.test')->firstOrFail();

    $this->actingAs($member, 'member')->get($url)
        ->assertRedirect($this->base)
        ->assertSessionHas('verification_status', 'Email Anda sudah terverifikasi.');
});

it('menolak tautan verifikasi yang diubah atau kedaluwarsa', function (): void {
    $url = registerAndGetVerificationUrl($this);
    $member = Member::query()->where('email', 'budi@example.test')->firstOrFail();
    $invalid = 'Tautan verifikasi tidak berlaku atau sudah kedaluwarsa. Masuk, lalu minta tautan baru.';

    $this->get(str_replace('/'.$member->id.'/', '/'.($member->id + 1).'/', $url))
        ->assertRedirect($this->base.'/login')->assertSessionHas('verification_status', $invalid);

    $this->get($url.'x')->assertRedirect($this->base.'/login')->assertSessionHas('verification_status', $invalid);

    $this->travel(61)->minutes();
    $this->get($url)->assertRedirect($this->base.'/login')->assertSessionHas('verification_status', $invalid);

    expect($member->refresh()->hasVerifiedEmail())->toBeFalse();
});

it('tidak menerima tautan verifikasi setelah email member berganti', function (): void {
    $url = registerAndGetVerificationUrl($this);
    Member::query()->where('email', 'budi@example.test')->update(['email' => 'baru@example.test']);

    $this->get($url)->assertSessionHas('verification_status', 'Tautan verifikasi tidak berlaku atau sudah kedaluwarsa. Masuk, lalu minta tautan baru.');
    expect(Member::query()->where('email', 'baru@example.test')->firstOrFail()->hasVerifiedEmail())->toBeFalse();
});

it('mengingatkan member yang belum terverifikasi dan mengirim ulang tautan', function (): void {
    $member = Member::factory()->create(['email_verified_at' => null]);

    $this->actingAs($member, 'member')->get($this->base.'/')
        ->assertSee('Email Anda belum diverifikasi.')
        ->assertSee('action="'.$this->base.'/email/verification-notification"', false);

    $this->actingAs($member, 'member')->from($this->base.'/')->post($this->base.'/email/verification-notification')
        ->assertRedirect($this->base.'/')
        ->assertSessionHas('verification_status', 'Tautan verifikasi baru sudah dikirim. Periksa email Anda.');

    Notification::assertSentTo($member, MemberVerifyEmail::class);
});

it('tidak mengirim ulang tautan untuk member yang sudah terverifikasi', function (): void {
    $member = Member::factory()->create();

    $this->actingAs($member, 'member')->get($this->base.'/')->assertDontSee('Email Anda belum diverifikasi.');

    $this->actingAs($member, 'member')->from($this->base.'/')->post($this->base.'/email/verification-notification')
        ->assertSessionHas('verification_status', 'Email Anda sudah terverifikasi.');

    Notification::assertNothingSent();
});

it('meminta tamu masuk sebelum mengirim ulang tautan', function (): void {
    $this->post($this->base.'/email/verification-notification')->assertRedirect($this->base.'/login');
});

it('menulis email verifikasi dan email akun terdaftar berbahasa Indonesia', function (): void {
    $member = Member::factory()->create();

    $verify = (new MemberVerifyEmail($this->base.'/email/verify/1/abc'))->toMail($member);
    $existing = (new MemberAlreadyRegistered($this->base.'/login', $this->base.'/forgot-password'))->toMail($member);

    expect($verify->subject)->toBe('Verifikasi email akun Anda')
        ->and($verify->actionUrl)->toBe($this->base.'/email/verify/1/abc')
        ->and((string) $verify->render())->toContain('berlaku selama 60 menit')
        ->and($existing->subject)->toBe('Anda sudah punya akun')
        ->and($existing->actionUrl)->toBe($this->base.'/login')
        ->and((string) $existing->render())->toContain($this->base.'/forgot-password');
});

it('menampilkan formulir dan mengirim email dalam bahasa yang dipilih', function (): void {
    $this->withSession([SetLocale::SESSION_KEY => 'en'])->get($this->base.'/register')
        ->assertSee('Sign up')
        ->assertSee('data-language="en"', false);

    $this->withSession([SetLocale::SESSION_KEY => 'en'])->post($this->base.'/register', registration());

    Notification::assertSentTo(Member::query()->where('email', 'budi@example.test')->firstOrFail(), MemberVerifyEmail::class, fn (MemberVerifyEmail $notification): bool => $notification->locale === 'en');
});

it('menautkan halaman masuk dan halaman daftar satu sama lain', function (): void {
    $this->get($this->base.'/login')->assertSee('href="'.$this->base.'/register"', false);
    $this->get($this->base.'/register')->assertSee('href="'.$this->base.'/login"', false);
});

it('mengalihkan alamat pendaftaran situs lama', function (): void {
    $this->get($this->base.'/registrasi')->assertStatus(301)->assertRedirect($this->base.'/register');
    $this->get('http://dominicgroups.test/registrasi')->assertStatus(301)->assertRedirect('http://dominicgroups.test/register');
});
