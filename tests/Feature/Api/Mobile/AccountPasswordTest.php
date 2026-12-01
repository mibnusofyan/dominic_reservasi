<?php

declare(strict_types=1);

use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Notifications\MemberEmailCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\MobileAccount;

/*
 * Lupa password dengan kode (keputusan M-06) dan ganti password API mobile (docs/mobile/KONTRAK-API.md §4.4.5 dan §4.4.7).
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    $this->withHeader('Accept-Language', 'id');
    MobileAccount::countries();
    Notification::fake();
});

function mobileForgot(string $email = MobileAccount::EMAIL): TestResponse
{
    return test()->postJson('/api/mobile/v1/auth/forgot-password', ['email' => $email]);
}

function mobileReset(string $code, string $password = 'password-baru-1', string $email = MobileAccount::EMAIL): TestResponse
{
    return test()->postJson('/api/mobile/v1/auth/reset-password', [
        'email' => $email,
        'code' => $code,
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

/**
 * @param  array<string, mixed>  $body
 */
function mobileChangePassword(string $token, array $body): TestResponse
{
    return test()->withToken($token)->putJson('/api/mobile/v1/me/password', $body);
}

it('menjawab lupa password sama untuk semua email dan hanya mengirim kode ke member terdaftar', function (): void {
    $member = MobileAccount::member();
    Member::factory()->create(['email' => 'dihapus@example.test'])->delete();

    $answers = collect([MobileAccount::EMAIL, 'tidak-ada@example.test', 'dihapus@example.test'])
        ->map(fn (string $email): array => mobileForgot($email)->assertStatus(202)->json('data'))
        ->map(fn (array $data): array => [$data['expires_at'], $data['resend_available_at']]);

    expect($answers->unique()->all())->toBe([['2026-11-30T09:30:00+07:00', '2026-11-30T09:01:00+07:00']]);
    Notification::assertSentToTimes($member, MemberEmailCode::class, 1);
    Notification::assertCount(1);
});

it('menerapkan jeda 60 detik juga untuk email yang tidak terdaftar', function (string $email): void {
    MobileAccount::member();

    mobileForgot($email)->assertStatus(202);
    mobileForgot($email)->assertTooManyRequests()->assertHeader('Retry-After', '60');
})->with(['terdaftar' => [MobileAccount::EMAIL], 'tidak terdaftar' => ['tidak-ada@example.test']]);

it('mengganti password, menghapus MD5 lama, memverifikasi email, dan menghapus semua token', function (): void {
    $member = MobileAccount::member(['password' => null, 'legacy_password' => md5('sandi-lama'), 'email_verified_at' => null, 'remember_token' => 'token-lama']);
    MobileAccount::token($member);
    MobileAccount::token($member, MobileAccount::OTHER_DEVICE);

    mobileForgot()->assertStatus(202);
    mobileReset(MobileAccount::sentCode($member, AuthCodePurpose::ResetPassword))
        ->assertOk()
        ->assertExactJson(['data' => null, 'meta' => []]);

    $member->refresh();
    expect(Hash::check('password-baru-1', (string) $member->password))->toBeTrue()
        ->and($member->legacy_password)->toBeNull()
        ->and($member->remember_token)->not->toBe('token-lama')
        ->and($member->email_verified_at)->not->toBeNull()
        ->and(PersonalAccessToken::query()->count())->toBe(0);

    $this->postJson('/api/mobile/v1/auth/login', ['email' => MobileAccount::EMAIL, 'password' => 'sandi-lama', 'device_id' => MobileAccount::DEVICE])
        ->assertUnauthorized();
    $this->postJson('/api/mobile/v1/auth/login', ['email' => MobileAccount::EMAIL, 'password' => 'password-baru-1', 'device_id' => MobileAccount::DEVICE])
        ->assertOk();
});

it('menolak kode reset yang salah, kedaluwarsa, atau tidak pernah diminta', function (): void {
    $member = MobileAccount::member();

    mobileReset('123456')->assertUnprocessable()->assertJsonPath('error.code', 'CODE_EXPIRED');

    mobileForgot()->assertStatus(202);
    $code = MobileAccount::sentCode($member, AuthCodePurpose::ResetPassword);
    mobileReset(MobileAccount::wrongCode($code))->assertJsonPath('error.code', 'CODE_INVALID');

    $this->travel(30)->minutes();
    mobileReset($code)->assertJsonPath('error.code', 'CODE_EXPIRED');
    expect(Hash::check(MobileAccount::PASSWORD, (string) $member->refresh()->password))->toBeTrue();
});

it('menjawab kode reset untuk email tidak terdaftar seperti kode yang salah', function (): void {
    mobileForgot('tidak-ada@example.test')->assertStatus(202);

    mobileReset('123456', email: 'tidak-ada@example.test')->assertJsonPath('error.code', 'CODE_INVALID');
});

it('tidak menerima kode pendaftaran untuk reset password', function (): void {
    $member = MobileAccount::member(['email_verified_at' => null]);
    $this->postJson('/api/mobile/v1/auth/register', [
        'first_name' => 'Rina', 'email' => MobileAccount::EMAIL, 'country_id' => 100,
        'password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1', 'privacy' => true,
    ])->assertStatus(202);

    mobileReset(MobileAccount::sentCode($member, AuthCodePurpose::Register))->assertJsonPath('error.code', 'CODE_EXPIRED');
});

it('akun Google tanpa password bisa membuat password lewat lupa password', function (): void {
    $member = MobileAccount::member(['password' => null]);

    mobileForgot()->assertStatus(202);
    mobileReset(MobileAccount::sentCode($member, AuthCodePurpose::ResetPassword))->assertOk();

    expect($member->refresh()->hasPassword())->toBeTrue();
});

it('mengganti password setelah memeriksa password saat ini, juga MD5 lama', function (): void {
    $member = MobileAccount::member(['password' => null, 'legacy_password' => md5('sandi-lama')]);
    $token = MobileAccount::token($member);

    mobileChangePassword($token, ['current_password' => 'salah', 'password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1'])
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.current_password.0', 'Password saat ini salah.');

    mobileChangePassword($token, ['current_password' => 'sandi-lama', 'password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1'])
        ->assertOk()
        ->assertJsonPath('data.has_password', true);

    $member->refresh();
    expect(Hash::check('password-baru-1', (string) $member->password))->toBeTrue()
        ->and($member->legacy_password)->toBeNull();
});

it('mengganti password menghapus token perangkat lain tetapi mempertahankan token ini', function (): void {
    $member = MobileAccount::member(['remember_token' => 'token-lama']);
    $token = MobileAccount::token($member);
    $other = MobileAccount::token($member, MobileAccount::OTHER_DEVICE);

    mobileChangePassword($token, ['current_password' => MobileAccount::PASSWORD, 'password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1'])
        ->assertOk();

    expect(PersonalAccessToken::query()->pluck('name')->all())->toBe([MobileAccount::DEVICE])
        ->and($member->refresh()->remember_token)->not->toBe('token-lama');
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/mobile/v1/me')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($other)->getJson('/api/mobile/v1/me')->assertUnauthorized();
});

it('membuat password pertama tanpa password saat ini untuk akun Google', function (): void {
    $member = MobileAccount::member(['password' => null]);

    mobileChangePassword(MobileAccount::token($member), ['password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1'])
        ->assertOk()
        ->assertJsonPath('data.has_password', true);
});

it('memeriksa password baru seperti form situs', function (array $body, string $field): void {
    $member = MobileAccount::member();

    mobileChangePassword(MobileAccount::token($member), $body)
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with([
    'tanpa password saat ini' => [['password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1'], 'current_password'],
    'password pendek' => [['current_password' => MobileAccount::PASSWORD, 'password' => 'pendek1', 'password_confirmation' => 'pendek1'], 'password'],
    'konfirmasi berbeda' => [['current_password' => MobileAccount::PASSWORD, 'password' => 'password-baru-1', 'password_confirmation' => 'lain-1234'], 'password'],
]);

it('ganti password membutuhkan token', function (): void {
    $this->putJson('/api/mobile/v1/me/password', ['password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1'])
        ->assertUnauthorized();
});
