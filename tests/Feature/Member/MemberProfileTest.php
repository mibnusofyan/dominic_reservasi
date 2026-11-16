<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Country;
use App\Domain\Member\Member;
use App\Domain\Staff\Staff;
use App\Http\Middleware\SetLocale;
use App\Notifications\MemberConfirmEmailChange;
use App\Notifications\MemberEmailChanged;
use App\Notifications\MemberEmailInUse;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->base = 'http://satu.dominicgroups.test';
    $this->indonesia = Country::query()->create(['iso2' => 'ID', 'iso3' => 'IDN', 'name' => 'Indonesia', 'phone_code' => '62']);
    $this->malaysia = Country::query()->create(['iso2' => 'MY', 'iso3' => 'MYS', 'name' => 'Malaysia', 'phone_code' => '60']);
    Notification::fake();
});

/**
 * Isian formulir data diri yang benar.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function profileData(array $overrides = []): array
{
    return $overrides + [
        'first_name' => 'Siti',
        'last_name' => 'Aminah',
        'phone' => '+62 812-1111-2222',
        'country_id' => Country::query()->where('iso2', 'MY')->value('id'),
        'accepts_marketing' => '1',
    ];
}

/**
 * Meminta penggantian email, lalu mengambil tautan konfirmasi dari email yang dikirim ke alamat baru.
 */
function requestEmailChange(object $test, Member $member, string $newEmail = 'baru@example.test', ?string $password = 'password'): string
{
    $test->actingAs($member, 'member')
        ->post($test->base.'/profile/email', ['new_email' => $newEmail, 'email_password' => $password])
        ->assertRedirect($test->base.'/profile')
        ->assertSessionHasNoErrors();

    $url = null;
    Notification::assertSentOnDemand(MemberConfirmEmailChange::class, function (MemberConfirmEmailChange $notification, array $channels, AnonymousNotifiable $notifiable) use (&$url, $newEmail): bool {
        if ($notifiable->routes['mail'] !== $newEmail) {
            return false;
        }
        $url = $notification->url;

        return true;
    });

    return (string) $url;
}

// Data diri

it('menampilkan data member yang sedang masuk dan menautkannya dari menu akun', function (): void {
    $member = Member::factory()->create(['first_name' => 'Siti', 'last_name' => 'Aminah', 'email' => 'siti@example.test', 'phone' => '0812 3333 4444', 'country_id' => $this->malaysia->id]);

    $this->actingAs($member, 'member')->get($this->base.'/profile')
        ->assertOk()
        ->assertSee('<title>Profil saya', false)
        ->assertSee('value="Siti"', false)
        ->assertSee('value="0812 3333 4444"', false)
        ->assertSee('<option value="'.$this->malaysia->id.'" selected>Malaysia</option>', false)
        ->assertSee('siti@example.test')
        ->assertSee('terverifikasi')
        ->assertSee('Ganti password')
        ->assertSee('name="current_password"', false)
        ->assertSee('href="'.$this->base.'/profile"', false)
        ->assertSee('Profil saya');
});

it('memilih Indonesia untuk member lama yang negaranya kosong', function (): void {
    $member = Member::factory()->create(['country_id' => null]);

    $this->actingAs($member, 'member')->get($this->base.'/profile')
        ->assertSee('<option value="'.$this->indonesia->id.'" selected>Indonesia</option>', false);
});

it('menyimpan data diri', function (): void {
    $member = Member::factory()->create(['accepts_marketing' => false]);

    $this->actingAs($member, 'member')->put($this->base.'/profile', profileData(['last_name' => '  ']))
        ->assertRedirect($this->base.'/profile')
        ->assertSessionHas('profile_status', 'Data diri sudah disimpan.');

    $member->refresh();
    expect($member->first_name)->toBe('Siti')
        ->and($member->last_name)->toBeNull()
        ->and($member->phone)->toBe('+62 812-1111-2222')
        ->and($member->country_id)->toBe($this->malaysia->id)
        ->and($member->accepts_marketing)->toBeTrue();

    $this->actingAs($member, 'member')->put($this->base.'/profile', profileData(['accepts_marketing' => null]));
    expect($member->refresh()->accepts_marketing)->toBeFalse();
});

it('memeriksa isian data diri', function (): void {
    $member = Member::factory()->create(['first_name' => 'Asli']);

    $this->actingAs($member, 'member')->put($this->base.'/profile', profileData(['first_name' => '']))
        ->assertSessionHasErrors(['first_name' => 'Nama depan wajib diisi.']);
    $this->actingAs($member, 'member')->put($this->base.'/profile', profileData(['phone' => 'telepon saya']))
        ->assertSessionHasErrors(['phone' => 'Format nomor telepon tidak benar.']);
    $this->actingAs($member, 'member')->put($this->base.'/profile', profileData(['country_id' => 999999]))
        ->assertSessionHasErrors(['country_id' => 'Negara yang dipilih tidak tersedia.']);

    expect($member->refresh()->first_name)->toBe('Asli');
});

// Password

it('mengganti password setelah memeriksa password saat ini', function (): void {
    $member = Member::factory()->create(['password' => 'sandi-lama-123', 'remember_token' => 'token-lama']);

    $this->actingAs($member, 'member')->put($this->base.'/profile/password', [
        'current_password' => 'sandi-lama-123',
        'password' => 'sandi-baru-456',
        'password_confirmation' => 'sandi-baru-456',
    ])->assertRedirect($this->base.'/profile')->assertSessionHas('password_status', 'Password sudah disimpan.');

    $member->refresh();
    expect(Hash::check('sandi-baru-456', (string) $member->password))->toBeTrue()
        ->and($member->remember_token)->not->toBe('token-lama');
});

it('menolak password saat ini yang salah atau kosong', function (): void {
    $member = Member::factory()->create(['password' => 'sandi-lama-123']);
    $payload = ['password' => 'sandi-baru-456', 'password_confirmation' => 'sandi-baru-456'];

    $this->actingAs($member, 'member')->put($this->base.'/profile/password', $payload + ['current_password' => 'salah'])
        ->assertSessionHasErrors(['current_password' => 'Password saat ini salah.']);
    $this->actingAs($member, 'member')->put($this->base.'/profile/password', $payload)
        ->assertSessionHasErrors(['current_password' => 'Password saat ini wajib diisi.']);

    expect(Hash::check('sandi-lama-123', (string) $member->refresh()->password))->toBeTrue();
});

it('memeriksa panjang dan konfirmasi password baru', function (): void {
    $member = Member::factory()->create(['password' => 'sandi-lama-123']);

    $this->actingAs($member, 'member')->put($this->base.'/profile/password', ['current_password' => 'sandi-lama-123', 'password' => 'pendek', 'password_confirmation' => 'pendek'])
        ->assertSessionHasErrors(['password' => 'Password paling sedikit 8 karakter.']);
    $this->actingAs($member, 'member')->put($this->base.'/profile/password', ['current_password' => 'sandi-lama-123', 'password' => 'sandi-baru-456', 'password_confirmation' => 'lain-lagi-789'])
        ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak cocok.']);
});

it('menerima password MD5 sistem lama sebagai password saat ini', function (): void {
    $member = Member::factory()->create(['password' => null, 'legacy_password' => md5('sandi-lama')]);

    $this->actingAs($member, 'member')->put($this->base.'/profile/password', [
        'current_password' => 'sandi-lama',
        'password' => 'sandi-baru-456',
        'password_confirmation' => 'sandi-baru-456',
    ])->assertSessionHasNoErrors();

    $member->refresh();
    expect($member->legacy_password)->toBeNull()
        ->and(Hash::check('sandi-baru-456', (string) $member->password))->toBeTrue();
});

it('membuat password pertama untuk member yang hanya masuk lewat Google', function (): void {
    $member = Member::factory()->create(['password' => null, 'legacy_password' => null]);
    $member->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => '100000000000000000001']);

    $this->actingAs($member, 'member')->get($this->base.'/profile')
        ->assertSee('Buat password')
        ->assertSee('Terhubung dengan akun Google.')
        ->assertDontSee('name="current_password"', false)
        ->assertDontSee('name="email_password"', false);

    $this->actingAs($member, 'member')->put($this->base.'/profile/password', ['password' => 'sandi-baru-456', 'password_confirmation' => 'sandi-baru-456'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('sandi-baru-456', (string) $member->refresh()->password))->toBeTrue();
});

// Ganti email

it('mengirim tautan konfirmasi ke email baru tanpa langsung mengganti email', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test']);

    $this->actingAs($member, 'member')
        ->post($this->base.'/profile/email', ['new_email' => ' Baru@Example.TEST ', 'email_password' => 'password'])
        ->assertRedirect($this->base.'/profile')
        ->assertSessionHas('email_status', 'Kami sudah mengirim email ke baru@example.test. Ikuti petunjuk di dalamnya untuk menyelesaikan penggantian. Sampai saat itu, email lama tetap dipakai.');

    expect($member->refresh()->email)->toBe('lama@example.test');
    Notification::assertSentOnDemand(MemberConfirmEmailChange::class, fn (MemberConfirmEmailChange $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'baru@example.test'
        && str_starts_with($notification->url, $this->base.'/profile/email/confirm/'.$member->id.'?')
        && str_contains($notification->url, 'signature=')
        && $notification->locale === 'id');
});

it('menolak email yang sama, format salah, atau password salah', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test']);

    $this->actingAs($member, 'member')->post($this->base.'/profile/email', ['new_email' => 'LAMA@example.test', 'email_password' => 'password'])
        ->assertSessionHasErrors(['new_email' => 'Email baru sama dengan email Anda sekarang.']);
    $this->actingAs($member, 'member')->post($this->base.'/profile/email', ['new_email' => 'bukan-email', 'email_password' => 'password'])
        ->assertSessionHasErrors(['new_email' => 'Email baru harus berupa alamat email yang benar.']);
    $this->actingAs($member, 'member')->post($this->base.'/profile/email', ['new_email' => 'baru@example.test', 'email_password' => 'salah'])
        ->assertSessionHasErrors(['email_password' => 'Password saat ini salah.']);
    $this->actingAs($member, 'member')->post($this->base.'/profile/email', ['new_email' => 'baru@example.test'])
        ->assertSessionHasErrors(['email_password' => 'Password saat ini wajib diisi.']);

    Notification::assertNothingSent();
});

it('memberi jawaban yang sama untuk email milik akun lain dan memberi tahu pemiliknya', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test']);
    $owner = Member::factory()->create(['email' => 'dipakai@example.test']);

    $this->actingAs($member, 'member')->post($this->base.'/profile/email', ['new_email' => 'dipakai@example.test', 'email_password' => 'password'])
        ->assertRedirect($this->base.'/profile')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('email_status', 'Kami sudah mengirim email ke dipakai@example.test. Ikuti petunjuk di dalamnya untuk menyelesaikan penggantian. Sampai saat itu, email lama tetap dipakai.');

    Notification::assertSentTo($owner, MemberEmailInUse::class, fn (MemberEmailInUse $notification): bool => $notification->loginUrl === $this->base.'/login');
    Notification::assertNotSentTo(new AnonymousNotifiable, MemberConfirmEmailChange::class);
    expect($member->refresh()->email)->toBe('lama@example.test');
});

it('tidak mengirim apa pun untuk email milik akun yang sudah dihapus', function (): void {
    $member = Member::factory()->create();
    Member::factory()->create(['email' => 'dihapus@example.test'])->delete();

    $this->actingAs($member, 'member')->post($this->base.'/profile/email', ['new_email' => 'dihapus@example.test', 'email_password' => 'password'])
        ->assertSessionHasNoErrors();

    Notification::assertNothingSent();
});

it('mengganti email lewat tautan konfirmasi dan memberi tahu alamat lama', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test', 'email_verified_at' => null]);
    $url = requestEmailChange($this, $member);

    $this->actingAs($member, 'member')->get($url)
        ->assertRedirect($this->base.'/profile')
        ->assertSessionHas('verification_status', 'Email akun sudah diganti menjadi baru@example.test.');

    $member->refresh();
    expect($member->email)->toBe('baru@example.test')
        ->and($member->hasVerifiedEmail())->toBeTrue();

    Notification::assertSentOnDemand(MemberEmailChanged::class, fn (MemberEmailChanged $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'lama@example.test'
        && $notification->newEmail === 'baru@example.test');

    // Setelah itu member masuk dengan email baru.
    $this->post($this->base.'/logout');
    $this->post($this->base.'/login', ['email' => 'baru@example.test', 'password' => 'password'])->assertRedirect($this->base);
    $this->assertAuthenticatedAs($member, 'member');
});

it('mengizinkan member Google tanpa password meminta ganti email', function (): void {
    $member = Member::factory()->create(['password' => null, 'legacy_password' => null]);

    $url = requestEmailChange($this, $member, password: null);

    expect($url)->toContain('/profile/email/confirm/'.$member->id);
});

it('mengarahkan tautan konfirmasi ke halaman masuk atau beranda bila dibuka di luar akun itu', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test']);
    $url = requestEmailChange($this, $member);
    $this->post($this->base.'/logout');

    $this->get($url)
        ->assertRedirect($this->base.'/login')
        ->assertSessionHas('verification_status', 'Email akun sudah diganti menjadi baru@example.test.');

    $other = Member::factory()->create();
    $second = requestEmailChange($this, $member->refresh(), 'ketiga@example.test');
    $this->actingAs($other, 'member')->get($second)->assertRedirect($this->base);

    expect($member->refresh()->email)->toBe('ketiga@example.test');
});

it('menolak tautan konfirmasi yang diubah atau kedaluwarsa', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test']);
    $invalid = 'Tautan penggantian email tidak berlaku atau sudah kedaluwarsa. Minta tautan baru dari halaman profil.';
    $url = requestEmailChange($this, $member);

    $this->get(str_replace('baru%40example.test', 'lain%40example.test', $url))->assertSessionHas('verification_status', $invalid);
    $this->get($url.'x')->assertSessionHas('verification_status', $invalid);

    $this->travel(61)->minutes();
    $this->get($url)->assertSessionHas('verification_status', $invalid);

    expect($member->refresh()->email)->toBe('lama@example.test');
});

it('tidak menerima tautan konfirmasi lama setelah email berganti', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test']);
    $first = requestEmailChange($this, $member, 'satu@example.test');
    $second = requestEmailChange($this, $member, 'dua@example.test');

    $this->get($first)->assertSessionHas('verification_status', 'Email akun sudah diganti menjadi satu@example.test.');
    $this->get($second)->assertSessionHas('verification_status', 'Tautan penggantian email tidak berlaku atau sudah kedaluwarsa. Minta tautan baru dari halaman profil.');

    expect($member->refresh()->email)->toBe('satu@example.test');
});

it('tidak mengganti email bila alamat baru sudah dipakai akun lain saat tautan dibuka', function (): void {
    $member = Member::factory()->create(['email' => 'lama@example.test']);
    $url = requestEmailChange($this, $member);
    Member::factory()->create(['email' => 'baru@example.test']);

    $this->actingAs($member, 'member')->get($url)
        ->assertRedirect($this->base.'/profile')
        ->assertSessionHas('verification_status', 'Email itu sudah dipakai akun lain, jadi email akun tidak diganti.');

    expect($member->refresh()->email)->toBe('lama@example.test');
    Notification::assertNotSentTo(new AnonymousNotifiable, MemberEmailChanged::class);
});

it('menulis email ganti alamat dalam bahasa yang dipilih', function (): void {
    $member = Member::factory()->create();

    $this->withSession([SetLocale::SESSION_KEY => 'en'])->get($this->base.'/');
    $this->actingAs($member, 'member')->get($this->base.'/profile')->assertSee('My profile')->assertSee('Send confirmation link');
    $this->actingAs($member, 'member')->post($this->base.'/profile/email', ['new_email' => 'baru@example.test', 'email_password' => 'password']);

    Notification::assertSentOnDemand(MemberConfirmEmailChange::class, fn (MemberConfirmEmailChange $notification): bool => $notification->locale === 'en');

    app()->setLocale('en');
    $confirm = (new MemberConfirmEmailChange($this->base.'/profile/email/confirm/1'))->toMail(new AnonymousNotifiable);
    $changed = (new MemberEmailChanged('baru@example.test'))->toMail(new AnonymousNotifiable);
    $inUse = (new MemberEmailInUse($this->base.'/login'))->toMail($member);

    expect($confirm->subject)->toBe('Confirm the new email of your account')
        ->and($confirm->actionUrl)->toBe($this->base.'/profile/email/confirm/1')
        ->and($changed->subject)->toBe('The email of your account has been changed')
        ->and((string) $changed->render())->toContain('baru@example.test')
        ->and($inUse->subject)->toBe('This email address is already registered')
        ->and($inUse->actionUrl)->toBe($this->base.'/login');
});

// Isolasi data: member hanya bisa melihat dan mengubah datanya sendiri.

it('meminta tamu masuk sebelum membuka atau mengubah profil', function (): void {
    $member = Member::factory()->create(['first_name' => 'Asli']);

    $this->get($this->base.'/profile')->assertRedirect($this->base.'/login');
    $this->put($this->base.'/profile', profileData())->assertRedirect($this->base.'/login');
    $this->put($this->base.'/profile/password', ['password' => 'sandi-baru-456', 'password_confirmation' => 'sandi-baru-456'])->assertRedirect($this->base.'/login');
    $this->post($this->base.'/profile/email', ['new_email' => 'baru@example.test'])->assertRedirect($this->base.'/login');

    expect($member->refresh()->first_name)->toBe('Asli');
    Notification::assertNothingSent();
});

it('tidak menerima staf yang masuk ke panel admin sebagai member', function (): void {
    $staff = Staff::factory()->create();

    $this->actingAs($staff, 'staff')->get($this->base.'/profile')->assertRedirect($this->base.'/login');
});

it('hanya menampilkan dan mengubah data member yang sedang masuk', function (): void {
    $alice = Member::factory()->create(['first_name' => 'Alice', 'email' => 'alice@example.test', 'password' => 'sandi-alice-1']);
    $bob = Member::factory()->create(['first_name' => 'Bobby', 'email' => 'bob@example.test', 'phone' => '0811 0000 0000', 'password' => 'sandi-bob-12']);

    $this->actingAs($alice, 'member')->get($this->base.'/profile')
        ->assertSee('alice@example.test')
        ->assertDontSee('bob@example.test')
        ->assertDontSee('Bobby');

    // Kolom tambahan yang menyebut member lain diabaikan.
    $this->actingAs($alice, 'member')->put($this->base.'/profile', profileData([
        'id' => $bob->id,
        'member_id' => $bob->id,
        'email' => 'bob@example.test',
        'first_name' => 'Diubah',
    ]))->assertSessionHasNoErrors();

    $this->actingAs($alice, 'member')->put($this->base.'/profile/password', [
        'id' => $bob->id,
        'current_password' => 'sandi-alice-1',
        'password' => 'sandi-baru-456',
        'password_confirmation' => 'sandi-baru-456',
    ])->assertSessionHasNoErrors();

    $alice->refresh();
    $bob->refresh();
    expect($alice->first_name)->toBe('Diubah')
        ->and($alice->email)->toBe('alice@example.test')
        ->and(Hash::check('sandi-baru-456', (string) $alice->password))->toBeTrue()
        ->and($bob->first_name)->toBe('Bobby')
        ->and($bob->phone)->toBe('0811 0000 0000')
        ->and(Hash::check('sandi-bob-12', (string) $bob->password))->toBeTrue();
});

it('tidak bisa memakai tautan konfirmasi email untuk member lain', function (): void {
    $alice = Member::factory()->create(['email' => 'alice@example.test']);
    $bob = Member::factory()->create(['email' => 'bob@example.test']);
    $url = requestEmailChange($this, $alice, 'pengambil@example.test');

    $this->actingAs($alice, 'member')
        ->get(str_replace('/confirm/'.$alice->id.'?', '/confirm/'.$bob->id.'?', $url))
        ->assertSessionHas('verification_status', 'Tautan penggantian email tidak berlaku atau sudah kedaluwarsa. Minta tautan baru dari halaman profil.');

    expect($bob->refresh()->email)->toBe('bob@example.test')
        ->and($alice->refresh()->email)->toBe('alice@example.test');
});

// Berhenti berlangganan

it('berhenti berlangganan email promosi lewat tautan bertanda tangan', function (): void {
    // Email massal dibuat di luar request member, jadi tautannya memakai alamat situs dari konfigurasi.
    URL::forceRootUrl('http://dominicgroups.test');
    $member = Member::factory()->create(['accepts_marketing' => true]);
    $url = $member->unsubscribeUrl();

    expect($url)->toStartWith('http://dominicgroups.test/unsubscribe/'.$member->id.'?signature=');

    $this->get($url)
        ->assertOk()
        ->assertSee('Tekan tombol di bawah untuk berhenti menerima email promo')
        ->assertSee('action="'.e($url).'"', false);

    // Membuka tautan saja belum mengubah apa pun; pemindai email ikut membuka tautan.
    expect($member->refresh()->accepts_marketing)->toBeTrue();

    $this->post($url)->assertOk()->assertSee('Anda tidak akan menerima email promo dan penawaran lagi.');
    expect($member->refresh()->accepts_marketing)->toBeFalse();

    $this->get($url)->assertSee('Anda sudah tidak berlangganan email promo dan penawaran.')->assertDontSee('<form method="POST" action="'.e($url).'"', false);
});

it('menolak tautan berhenti berlangganan yang diubah untuk member lain', function (): void {
    URL::forceRootUrl($this->base);
    $alice = Member::factory()->create(['accepts_marketing' => true]);
    $bob = Member::factory()->create(['accepts_marketing' => true]);
    $forged = str_replace('/unsubscribe/'.$alice->id.'?', '/unsubscribe/'.$bob->id.'?', $alice->unsubscribeUrl());
    $invalid = 'Tautan ini tidak berlaku. Masuk, lalu atur langganan email promo di halaman profil.';

    $this->get($forged)->assertOk()->assertSee($invalid);
    $this->post($forged)->assertOk()->assertSee($invalid);
    $this->post($this->base.'/unsubscribe/'.$bob->id)->assertSee($invalid);
    $this->post($this->base.'/unsubscribe/abc?signature=x')->assertSee($invalid);

    expect($bob->refresh()->accepts_marketing)->toBeTrue()
        ->and($alice->refresh()->accepts_marketing)->toBeTrue();
});

it('menerima berhenti berlangganan sekali klik tanpa token CSRF, tetapi tidak di halaman lain', function (): void {
    // Middleware CSRF dilewati saat tes, jadi diperiksa langsung dengan pemeriksaan tes dimatikan.
    $this->app->make(Kernel::class);
    $middleware = new class($this->app, $this->app->make('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };
    $passes = function (string $path) use ($middleware): bool {
        $request = Request::create($this->base.$path, 'POST');
        $request->setLaravelSession($this->app->make('session.store'));

        try {
            $middleware->handle($request, fn () => new Response('ok'));

            return true;
        } catch (TokenMismatchException) {
            return false;
        }
    };

    expect($passes('/unsubscribe/5'))->toBeTrue()
        ->and($passes('/profile/email'))->toBeFalse()
        ->and($passes('/unsubscribe'))->toBeFalse();
});

it('menjelaskan cara berhenti berlangganan bagi tautan email lama', function (): void {
    $this->get($this->base.'/un-subscribe/tamu@example.test')
        ->assertStatus(301)
        ->assertRedirect($this->base.'/unsubscribe');

    $this->get($this->base.'/unsubscribe')
        ->assertOk()
        ->assertSee('masuk ke akun Anda, lalu hapus centang langganan di halaman profil')
        ->assertSee('href="'.$this->base.'/profile"', false);

    $this->get('http://dominicgroups.test/un-subscribe/tamu@example.test')->assertRedirect('http://dominicgroups.test/unsubscribe');
});

it('mengalihkan alamat profil situs lama', function (): void {
    $this->get($this->base.'/profil')->assertStatus(301)->assertRedirect($this->base.'/profile');
    $this->get('http://dominicgroups.test/profil')->assertStatus(301)->assertRedirect('http://dominicgroups.test/profile');
});
