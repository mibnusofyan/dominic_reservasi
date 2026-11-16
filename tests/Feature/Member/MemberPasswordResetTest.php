<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Member;
use App\Domain\Staff\Staff;
use App\Http\Middleware\SetLocale;
use App\Notifications\MemberResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu']);
    $this->base = 'http://satu.dominicgroups.test';
    Notification::fake();
});

/**
 * Data formulir pengaturan password.
 *
 * @return array<string, string>
 */
function resetPayload(string $token, string $email, string $password = 'sandi-baru-123', ?string $confirmation = null): array
{
    return ['token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation ?? $password];
}

it('mengirim tautan yang mengarah ke situs yang sedang dibuka', function (): void {
    $member = Member::factory()->create(['email' => 'tamu@example.test']);

    $this->post($this->base.'/forgot-password', ['email' => ' Tamu@Example.test'])
        ->assertSessionHas('status', 'Bila email itu terdaftar, tautan untuk mengatur password sudah dikirim. Periksa juga folder spam.');

    Notification::assertSentTo($member, MemberResetPassword::class, fn (MemberResetPassword $notification): bool => str_starts_with($notification->url, $this->base.'/reset-password/')
        && str_contains($notification->url, 'email=tamu%40example.test')
        && $notification->locale === 'id');
});

it('mengirim tautan dari situs grup ke situs grup', function (): void {
    $member = Member::factory()->create(['email' => 'tamu@example.test']);

    $this->post('http://dominicgroups.test/forgot-password', ['email' => 'tamu@example.test']);

    Notification::assertSentTo($member, MemberResetPassword::class, fn (MemberResetPassword $notification): bool => str_starts_with($notification->url, 'http://dominicgroups.test/reset-password/'));
});

it('mengirim email dalam bahasa yang dipilih member', function (): void {
    $member = Member::factory()->create(['email' => 'tamu@example.test']);

    $this->withSession([SetLocale::SESSION_KEY => 'en'])
        ->post($this->base.'/forgot-password', ['email' => 'tamu@example.test'])
        ->assertSessionHas('status', 'If that email is registered, we have sent a link to set your password. Please also check your spam folder.');

    Notification::assertSentTo($member, MemberResetPassword::class, fn (MemberResetPassword $notification): bool => $notification->locale === 'en');
});

it('memberi jawaban yang sama untuk email yang tidak terdaftar, member yang dihapus, dan staf', function (): void {
    Member::factory()->create(['email' => 'dihapus@example.test'])->delete();
    Staff::factory()->create(['email' => 'staf@example.test']);

    foreach (['tidak-ada@example.test', 'dihapus@example.test', 'staf@example.test'] as $email) {
        $this->post($this->base.'/forgot-password', ['email' => $email])
            ->assertSessionHas('status', 'Bila email itu terdaftar, tautan untuk mengatur password sudah dikirim. Periksa juga folder spam.')
            ->assertSessionHasNoErrors();
    }

    Notification::assertNothingSent();
});

it('menulis email berbahasa Indonesia, termasuk teks bawaan template', function (): void {
    $member = Member::factory()->create(['email' => 'tamu@example.test']);
    $mail = (new MemberResetPassword('http://satu.dominicgroups.test/reset-password/token-uji'))->toMail($member);

    expect($mail->subject)->toBe('Atur password akun Anda')
        ->and($mail->actionText)->toBe('Atur password')
        ->and($mail->actionUrl)->toBe('http://satu.dominicgroups.test/reset-password/token-uji');

    $html = (string) $mail->render();

    expect($html)->toContain('berlaku selama 60 menit')
        ->and($html)->toContain('Bila tombol')
        ->and($html)->toContain('Hak cipta dilindungi.')
        ->and($html)->not->toContain('trouble clicking');
});

it('mengganti password MD5 lama dan menandai email terverifikasi', function (): void {
    $member = Member::factory()->create([
        'email' => 'lama@example.test', 'password' => null, 'legacy_password' => md5('sandi-lama'), 'email_verified_at' => null,
    ]);
    $token = Password::broker('members')->createToken($member);

    $this->get($this->base.'/reset-password/'.$token.'?email=lama@example.test')
        ->assertOk()
        ->assertSee('value="lama@example.test"', false);

    $this->post($this->base.'/reset-password', resetPayload($token, 'lama@example.test'))
        ->assertRedirect($this->base.'/login')
        ->assertSessionHas('status', 'Password sudah diatur. Silakan masuk.');

    $member->refresh();
    expect($member->legacy_password)->toBeNull()
        ->and(Hash::check('sandi-baru-123', (string) $member->password))->toBeTrue()
        ->and($member->email_verified_at)->not->toBeNull();

    // Password lama tidak berlaku lagi; password baru berlaku.
    $this->post($this->base.'/login', ['email' => 'lama@example.test', 'password' => 'sandi-lama'])->assertSessionHasErrors('email');
    $this->post($this->base.'/login', ['email' => 'lama@example.test', 'password' => 'sandi-baru-123'])->assertRedirect($this->base);
    $this->assertAuthenticatedAs($member, 'member');
});

it('membuat password pertama untuk member yang selama ini hanya masuk lewat Google', function (): void {
    $member = Member::factory()->create(['email' => 'google@example.test', 'password' => null, 'legacy_password' => null]);
    $token = Password::broker('members')->createToken($member);

    $this->post($this->base.'/reset-password', resetPayload($token, 'google@example.test'))->assertRedirect($this->base.'/login');

    $this->post($this->base.'/login', ['email' => 'google@example.test', 'password' => 'sandi-baru-123'])->assertRedirect($this->base);
    $this->assertAuthenticatedAs($member, 'member');
});

it('menolak token yang salah dan token yang sudah dipakai', function (): void {
    $member = Member::factory()->create(['email' => 'tamu@example.test', 'password' => 'sandi-awal-123']);
    $token = Password::broker('members')->createToken($member);

    $this->post($this->base.'/reset-password', resetPayload('token-salah', 'tamu@example.test'))
        ->assertSessionHasErrors(['email' => 'Tautan ini tidak berlaku atau sudah kedaluwarsa. Minta tautan baru.']);
    expect(Hash::check('sandi-awal-123', (string) $member->refresh()->password))->toBeTrue();

    $this->post($this->base.'/reset-password', resetPayload($token, 'tamu@example.test'))->assertRedirect($this->base.'/login');
    $this->post($this->base.'/reset-password', resetPayload($token, 'tamu@example.test', 'sandi-lain-456'))->assertSessionHasErrors('email');

    expect(Hash::check('sandi-baru-123', (string) $member->refresh()->password))->toBeTrue();
});

it('menolak password yang terlalu pendek atau tidak sama', function (): void {
    $member = Member::factory()->create(['email' => 'tamu@example.test']);
    $token = Password::broker('members')->createToken($member);

    $this->post($this->base.'/reset-password', resetPayload($token, 'tamu@example.test', 'pendek'))
        ->assertSessionHasErrors(['password' => 'Password paling sedikit 8 karakter.']);

    $this->post($this->base.'/reset-password', resetPayload($token, 'tamu@example.test', 'sandi-baru-123', 'sandi-lain-456'))
        ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak cocok.']);
});

it('menautkan halaman masuk ke halaman lupa password', function (): void {
    $this->get($this->base.'/login')->assertSee('href="'.$this->base.'/forgot-password"', false);
    $this->get($this->base.'/forgot-password')->assertOk()->assertSee('action="'.$this->base.'/forgot-password"', false);
});

it('mengalihkan alamat lupa password situs lama', function (): void {
    $this->get($this->base.'/reset/password/member')->assertStatus(301)->assertRedirect($this->base.'/forgot-password');
    $this->get($this->base.'/reset/insert-new-form/token-lama')->assertStatus(301)->assertRedirect($this->base.'/forgot-password');
});
