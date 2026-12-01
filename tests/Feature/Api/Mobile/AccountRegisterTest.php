<?php

declare(strict_types=1);

use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCode;
use App\Notifications\MemberAlreadyRegistered;
use App\Notifications\MemberEmailCode;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\MobileAccount;

/*
 * Pendaftaran dengan kode email (keputusan M-05, docs/mobile/KONTRAK-API.md §4.4.3 dan §4.4.4), termasuk kasus black-box
 * Inkremen 2: kode salah lima kali, kode kedaluwarsa, kirim ulang sebelum 60 detik, dan panjang telepon.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    $this->withHeader('Accept-Language', 'id');
    MobileAccount::countries();
    Notification::fake();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function mobileRegister(array $overrides = []): TestResponse
{
    return test()->postJson('/api/mobile/v1/auth/register', [
        'first_name' => 'Rina',
        'last_name' => 'Wulandari',
        'email' => MobileAccount::EMAIL,
        'phone' => '081234567890',
        'country_id' => 100,
        'password' => 'password-baru-1',
        'password_confirmation' => 'password-baru-1',
        'privacy' => true,
        'accepts_marketing' => true,
        ...$overrides,
    ]);
}

function mobileVerifyRegistration(string $code, string $email = MobileAccount::EMAIL): TestResponse
{
    return test()->postJson('/api/mobile/v1/auth/register/verify', ['email' => $email, 'code' => $code, 'device_id' => MobileAccount::DEVICE]);
}

function registeredMember(): Member
{
    return Member::query()->where('email', MobileAccount::EMAIL)->sole();
}

it('membuat member dan mengirim kode untuk email baru', function (): void {
    mobileRegister(['email' => ' Rina@Example.TEST '])
        ->assertStatus(202)
        ->assertExactJson(['data' => [
            'email' => MobileAccount::EMAIL,
            'expires_at' => '2026-11-30T09:30:00+07:00',
            'resend_available_at' => '2026-11-30T09:01:00+07:00',
        ], 'meta' => []]);

    $member = registeredMember();
    expect($member->first_name)->toBe('Rina')
        ->and($member->last_name)->toBe('Wulandari')
        ->and($member->phone)->toBe('081234567890')
        ->and($member->country_id)->toBe(100)
        ->and($member->accepts_marketing)->toBeTrue()
        ->and($member->email_verified_at)->toBeNull()
        ->and($member->joined_at?->toDateString())->toBe('2026-11-30')
        ->and(Hash::check('password-baru-1', (string) $member->password))->toBeTrue();

    Notification::assertSentTo($member, MemberEmailCode::class, function (MemberEmailCode $notification) use ($member): bool {
        $mail = $notification->toMail($member);

        return $notification->purpose === AuthCodePurpose::Register
            && preg_match('/^\d{6}$/', $notification->code) === 1
            && $notification->locale === 'id'
            && $mail->subject === 'Kode verifikasi pendaftaran'
            && in_array('**'.$notification->code.'**', $mail->introLines, true);
    });
});

it('menerima pendaftaran tanpa isian opsional sama sekali', function (): void {
    $this->postJson('/api/mobile/v1/auth/register', [
        'first_name' => 'Rina',
        'email' => MobileAccount::EMAIL,
        'country_id' => 100,
        'password' => 'password-baru-1',
        'password_confirmation' => 'password-baru-1',
        'privacy' => true,
    ])->assertStatus(202);

    $member = registeredMember();
    expect([$member->last_name, $member->phone, $member->accepts_marketing])->toBe([null, null, false]);
});

it('mengirim email "sudah terdaftar" situs untuk email terverifikasi, tanpa kode dan tanpa mengubah akun', function (): void {
    $member = MobileAccount::member();

    mobileRegister()->assertStatus(202)->assertJsonPath('data.email', MobileAccount::EMAIL);

    Notification::assertSentTo($member, MemberAlreadyRegistered::class, fn (MemberAlreadyRegistered $notification): bool => $notification->loginUrl === 'https://example.test/login'
        && $notification->resetUrl === 'https://example.test/forgot-password');
    Notification::assertNotSentTo($member, MemberEmailCode::class);
    expect(Hash::check(MobileAccount::PASSWORD, (string) $member->refresh()->password))->toBeTrue();
});

it('mengirim kode untuk email terdaftar yang belum terverifikasi tanpa mengubah password', function (): void {
    $member = MobileAccount::member(['email_verified_at' => null]);

    mobileRegister()->assertStatus(202);

    Notification::assertSentTo($member, MemberEmailCode::class);
    $member->refresh();
    expect(Hash::check(MobileAccount::PASSWORD, (string) $member->password))->toBeTrue()
        ->and($member->first_name)->toBe('Rina');
});

it('tidak mengirim apa pun untuk email akun yang dihapus', function (): void {
    MobileAccount::member()->delete();

    mobileRegister()->assertStatus(202);

    Notification::assertNothingSent();
});

it('menjawab pendaftaran dan verifikasinya sama untuk email baru, terdaftar, belum terverifikasi, dan dihapus', function (): void {
    Member::factory()->create(['email' => 'terdaftar@example.test']);
    Member::factory()->create(['email' => 'belum@example.test', 'email_verified_at' => null]);
    Member::factory()->create(['email' => 'dihapus@example.test'])->delete();

    $answers = collect(['baru@example.test', 'terdaftar@example.test', 'belum@example.test', 'dihapus@example.test'])
        ->map(function (string $email): array {
            $registered = mobileRegister(['email' => $email])->assertStatus(202)->json('data');
            $verified = mobileVerifyRegistration('123456', $email)->assertUnprocessable()->json('error.code');

            return [$registered['expires_at'], $registered['resend_available_at'], $verified];
        });

    // 1 dari sejuta: kode acak member baru atau yang belum terverifikasi kebetulan 123456.
    expect($answers->unique()->all())->toBe([['2026-11-30T09:30:00+07:00', '2026-11-30T09:01:00+07:00', 'CODE_INVALID']]);
});

it('memakai password pendaftaran yang kodenya dibuktikan, memverifikasi email, mengakhiri sesi lain, lalu masuk', function (): void {
    // Orang lain mendaftar lebih dulu dengan email ini dan masuk dengan passwordnya.
    $member = MobileAccount::member(['email_verified_at' => null, 'password' => 'password-orang-lain', 'remember_token' => 'token-lama']);
    $otherToken = MobileAccount::token($member, MobileAccount::OTHER_DEVICE);

    mobileRegister()->assertStatus(202);

    mobileVerifyRegistration(MobileAccount::sentCode($member, AuthCodePurpose::Register))
        ->assertCreated()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.member.id', $member->id)
        ->assertJsonPath('data.member.email_verified', true);

    $member->refresh();
    expect(Hash::check('password-baru-1', (string) $member->password))->toBeTrue()
        ->and($member->legacy_password)->toBeNull()
        ->and($member->remember_token)->not->toBe('token-lama')
        ->and($member->email_verified_at?->toDateTimeString())->toBe('2026-11-30 09:00:00')
        ->and(PersonalAccessToken::query()->pluck('name')->all())->toBe([MobileAccount::DEVICE]);

    app('auth')->forgetGuards();
    $this->withToken($otherToken)->getJson('/api/mobile/v1/me')->assertUnauthorized();
});

it('akun yang didaftarkan di aplikasi bisa masuk di situs', function (): void {
    mobileRegister()->assertStatus(202);
    mobileVerifyRegistration(MobileAccount::sentCode(registeredMember(), AuthCodePurpose::Register))->assertCreated();

    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->post('http://dominicgroups.test/login', ['email' => MobileAccount::EMAIL, 'password' => 'password-baru-1'])
        ->assertRedirect('http://dominicgroups.test');
    $this->assertAuthenticatedAs(registeredMember(), 'member');
});

it('menghabiskan kode setelah lima kali salah', function (): void {
    mobileRegister()->assertStatus(202);
    $code = MobileAccount::sentCode(registeredMember(), AuthCodePurpose::Register);

    foreach (range(1, 4) as $attempt) {
        mobileVerifyRegistration(MobileAccount::wrongCode($code))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'CODE_INVALID')
            ->assertJsonPath('error.fields.code.0', 'Kode salah.');
    }

    mobileVerifyRegistration(MobileAccount::wrongCode($code))->assertJsonPath('error.code', 'CODE_EXPIRED');

    // Semenit kemudian, setelah batas lima percobaan per menit (§4.5) pulih: kode yang benar pun ditolak.
    $this->travel(1)->minutes();
    mobileVerifyRegistration($code)->assertUnprocessable()->assertJsonPath('error.code', 'CODE_EXPIRED');

    expect(registeredMember()->email_verified_at)->toBeNull();
});

it('menolak kode setelah 30 menit', function (): void {
    mobileRegister()->assertStatus(202);
    $code = MobileAccount::sentCode(registeredMember(), AuthCodePurpose::Register);

    $this->travel(30)->minutes();
    mobileVerifyRegistration($code)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CODE_EXPIRED')
        ->assertJsonPath('error.message', 'Kode sudah tidak berlaku. Minta kode baru.');
});

it('menerima kode sampai detik terakhir masa berlakunya', function (): void {
    mobileRegister()->assertStatus(202);
    $code = MobileAccount::sentCode(registeredMember(), AuthCodePurpose::Register);

    $this->travel(30 * 60 - 1)->seconds();
    mobileVerifyRegistration($code)->assertCreated();
});

it('menolak kirim ulang sebelum 60 detik dan mengganti kode lama sesudahnya', function (): void {
    mobileRegister()->assertStatus(202);
    $first = MobileAccount::sentCode(registeredMember(), AuthCodePurpose::Register);

    $this->travel(59)->seconds();
    $this->postJson('/api/mobile/v1/auth/register/resend', ['email' => MobileAccount::EMAIL])
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMITED')
        ->assertJsonPath('error.message', 'Kode baru bisa diminta lagi dalam 1 detik.')
        ->assertHeader('Retry-After', '1');

    $this->travel(1)->seconds();
    $this->postJson('/api/mobile/v1/auth/register/resend', ['email' => MobileAccount::EMAIL])
        ->assertStatus(202)
        ->assertJsonPath('data.expires_at', '2026-11-30T09:31:00+07:00')
        ->assertJsonPath('data.resend_available_at', '2026-11-30T09:02:00+07:00');
    $second = MobileAccount::sentCode(registeredMember(), AuthCodePurpose::Register);

    if ($first !== $second) {
        mobileVerifyRegistration($first)->assertJsonPath('error.code', 'CODE_INVALID');
    }
    mobileVerifyRegistration($second)->assertCreated();
    expect(Hash::check('password-baru-1', (string) registeredMember()->password))->toBeTrue();
});

it('menolak pendaftaran ulang sebelum 60 detik dengan jawaban yang sama untuk semua email', function (string $email): void {
    Member::factory()->create(['email' => 'terdaftar@example.test']);

    mobileRegister(['email' => $email])->assertStatus(202);
    mobileRegister(['email' => $email])->assertTooManyRequests()->assertHeader('Retry-After', '60');
})->with(['email baru' => ['baru@example.test'], 'email terdaftar' => ['terdaftar@example.test']]);

it('kirim ulang memakai password pendaftaran terakhir', function (): void {
    $member = MobileAccount::member(['email_verified_at' => null]);
    mobileRegister(['password' => 'pertama-123', 'password_confirmation' => 'pertama-123']);
    $this->travel(2)->minutes();
    mobileRegister(['password' => 'kedua-12345', 'password_confirmation' => 'kedua-12345']);
    $this->travel(2)->minutes();

    $this->postJson('/api/mobile/v1/auth/register/resend', ['email' => MobileAccount::EMAIL])->assertStatus(202);
    mobileVerifyRegistration(MobileAccount::sentCode($member, AuthCodePurpose::Register))->assertCreated();

    expect(Hash::check('kedua-12345', (string) $member->refresh()->password))->toBeTrue();
});

it('kirim ulang untuk email terverifikasi mengirim email "sudah terdaftar" lagi', function (): void {
    $member = MobileAccount::member();
    mobileRegister()->assertStatus(202);
    $this->travel(61)->seconds();

    $this->postJson('/api/mobile/v1/auth/register/resend', ['email' => MobileAccount::EMAIL])->assertStatus(202);

    Notification::assertSentToTimes($member, MemberAlreadyRegistered::class, 2);
    Notification::assertNotSentTo($member, MemberEmailCode::class);
});

it('menolak kirim ulang tanpa pendaftaran dalam 24 jam terakhir', function (): void {
    $this->postJson('/api/mobile/v1/auth/register/resend', ['email' => MobileAccount::EMAIL])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CODE_EXPIRED');

    mobileRegister()->assertStatus(202);
    $this->travel(24 * 60 * 60 + 1)->seconds();

    $this->postJson('/api/mobile/v1/auth/register/resend', ['email' => MobileAccount::EMAIL])
        ->assertUnprocessable()
        ->assertJsonPath('error.message', 'Pendaftaran untuk email ini tidak ditemukan atau sudah lewat 24 jam. Silakan daftar ulang.');
});

it('menerima telepon sesuai aturan form daftar situs', function (string $phone, bool $accepted): void {
    $response = mobileRegister(['phone' => $phone]);

    if ($accepted) {
        $response->assertStatus(202);
        expect(registeredMember()->phone)->toBe($phone);
    } else {
        $response->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['phone']]]);
        expect(Member::query()->count())->toBe(0);
    }
})->with([
    '10 digit' => ['0812345678', true],
    '11 digit' => ['08123456789', true],
    '19 digit' => ['0812345678901234567', true],
    '20 digit' => ['08123456789012345678', true],
    '21 digit' => ['081234567890123456789', false],
    '6 digit' => ['081234', false],
    'dengan tanda baca' => ['+62 812-3456-7890', true],
    'huruf' => ['0812-abcd-7890', false],
]);

it('memeriksa isian seperti form daftar situs', function (array $overrides, string $field): void {
    mobileRegister($overrides)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);

    expect(Member::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'nama depan kosong' => [['first_name' => '  '], 'first_name'],
    'email tidak valid' => [['email' => 'bukan-email'], 'email'],
    'password pendek' => [['password' => 'pendek1', 'password_confirmation' => 'pendek1'], 'password'],
    'konfirmasi berbeda' => [['password_confirmation' => 'lain-sekali-1'], 'password'],
    'negara tidak ada' => [['country_id' => 999], 'country_id'],
    'kebijakan privasi tidak disetujui' => [['privacy' => false], 'privacy'],
]);

it('menyimpan kode sebagai HMAC dan password pendaftaran terenkripsi', function (): void {
    mobileRegister()->assertStatus(202);
    $code = MobileAccount::sentCode(registeredMember(), AuthCodePurpose::Register);

    $row = DB::table('member_auth_codes')->sole();
    expect($row->code_hash)->toBe(hash_hmac('sha256', $code, (string) config('app.key')))
        ->and((string) $row->payload)->not->toContain('$2y$')
        ->and(MemberAuthCode::query()->sole()->payload)->toHaveKey('password');
});

it('mengirim email kode dalam bahasa permintaan', function (): void {
    $this->withHeader('Accept-Language', 'en-US,en;q=0.9');

    mobileRegister()->assertStatus(202);

    Notification::assertSentTo(registeredMember(), MemberEmailCode::class, fn (MemberEmailCode $notification): bool => $notification->locale === 'en');
});

it('menghapus kode yang lebih tua dari dua hari lewat pembersihan malam', function (): void {
    mobileRegister()->assertStatus(202);
    $this->travel(2)->days();
    mobileRegister(['email' => 'baru@example.test'])->assertStatus(202);
    $this->travel(1)->seconds();

    $this->artisan('model:prune', ['--model' => [MemberAuthCode::class]])->assertSuccessful();

    expect(MemberAuthCode::query()->pluck('email')->all())->toBe(['baru@example.test']);

    $prune = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'model:prune'));
    expect((string) $prune->command)->toContain('MemberAuthCode');
});

it('membatasi lima permintaan pendaftaran per jam untuk satu email', function (): void {
    foreach (range(1, 5) as $attempt) {
        mobileRegister()->assertStatus(202);
        $this->travel(61)->seconds();
    }

    mobileRegister()->assertTooManyRequests()->assertJsonPath('error.code', 'RATE_LIMITED');
});
