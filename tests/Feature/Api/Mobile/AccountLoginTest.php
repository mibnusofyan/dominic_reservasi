<?php

declare(strict_types=1);

use App\Domain\Member\Member;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\MobileAccount;

/*
 * Login email, token per perangkat, dan logout API mobile (docs/mobile/KONTRAK-API.md §4.1 dan §4.4.1).
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    $this->withHeader('Accept-Language', 'id');
    MobileAccount::countries();
});

function mobileLogin(string $email, string $password, string $device = MobileAccount::DEVICE): TestResponse
{
    return test()->postJson('/api/mobile/v1/auth/login', ['email' => $email, 'password' => $password, 'device_id' => $device]);
}

it('memasukkan member dan menerbitkan token untuk perangkat itu', function (): void {
    $member = MobileAccount::member();

    $response = mobileLogin(' Rina@Example.TEST ', MobileAccount::PASSWORD)
        ->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.expires_at', '2026-12-30T09:00:00+07:00')
        ->assertJsonPath('data.member.id', $member->id)
        ->assertJsonPath('data.member.email', MobileAccount::EMAIL);

    $token = PersonalAccessToken::query()->sole();
    expect($token->name)->toBe(MobileAccount::DEVICE)
        ->and($token->tokenable_id)->toBe($member->id);

    $this->withToken($response->json('data.token'))->getJson('/api/mobile/v1/me')
        ->assertOk()
        ->assertJsonPath('data.id', $member->id);
});

it('menjawab sama persis untuk email tidak terdaftar, password salah, akun tanpa password, dan akun yang dihapus', function (): void {
    MobileAccount::member();
    Member::factory()->create(['email' => 'google@example.test', 'password' => null]);
    Member::factory()->create(['email' => 'dihapus@example.test', 'password' => 'rahasia-hapus-1'])->delete();

    $answers = collect([
        mobileLogin('tidak-ada@example.test', MobileAccount::PASSWORD),
        mobileLogin(MobileAccount::EMAIL, 'password-salah'),
        mobileLogin('google@example.test', 'apa-saja-123'),
        mobileLogin('dihapus@example.test', 'rahasia-hapus-1'),
    ])->map(function ($response): string {
        $response->assertUnauthorized()->assertJsonPath('error.code', 'INVALID_CREDENTIALS');

        return (string) $response->getContent();
    });

    expect($answers->unique())->toHaveCount(1)
        ->and($answers->first())->toContain('Email atau password salah.')
        ->and(PersonalAccessToken::query()->count())->toBe(0);
});

it('menerima password MD5 sistem lama lalu meng-hash ulang, sehingga situs juga menerima password itu', function (): void {
    $member = MobileAccount::member(['password' => null, 'legacy_password' => md5('sandi-lama')]);

    mobileLogin(MobileAccount::EMAIL, 'sandi-lama')->assertOk()->assertJsonPath('data.member.has_password', true);

    $member->refresh();
    expect($member->legacy_password)->toBeNull()
        ->and(Hash::check('sandi-lama', (string) $member->password))->toBeTrue();

    // Situs memakai provider yang sama: password yang sama tetap berlaku di sana.
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->post('http://dominicgroups.test/login', ['email' => MobileAccount::EMAIL, 'password' => 'sandi-lama'])
        ->assertRedirect('http://dominicgroups.test');
    $this->assertAuthenticatedAs($member, 'member');
});

it('memasukkan member situs yang belum memverifikasi email, seperti situs', function (): void {
    MobileAccount::member(['email_verified_at' => null]);

    mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD)
        ->assertOk()
        ->assertJsonPath('data.member.email_verified', false);
});

it('mengganti token lama bila perangkat yang sama masuk lagi, tanpa mengganggu perangkat lain', function (): void {
    MobileAccount::member();

    $first = mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD)->json('data.token');
    $other = mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD, MobileAccount::OTHER_DEVICE)->json('data.token');
    $second = mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD)->json('data.token');

    expect(PersonalAccessToken::query()->count())->toBe(2);
    $this->withToken($first)->getJson('/api/mobile/v1/me')->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($second)->getJson('/api/mobile/v1/me')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($other)->getJson('/api/mobile/v1/me')->assertOk();
});

it('menolak token setelah 30 hari walaupun terus dipakai', function (): void {
    MobileAccount::member();
    $token = mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD)->json('data.token');

    foreach ([10, 10, 9] as $days) {
        $this->travel($days)->days();
        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/mobile/v1/me')->assertOk();
    }

    // 30 hari dan satu menit sejak diterbitkan.
    $this->travel(24 * 60 + 1)->minutes();
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/mobile/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('menolak token yang 14 hari tidak dipakai', function (): void {
    MobileAccount::member();
    $token = mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD)->json('data.token');

    // Hampir 14 hari: masih berlaku, dan pemakaian ini memulai hitungan idle baru.
    $this->travel(14 * 24 * 60 - 1)->minutes();
    $this->withToken($token)->getJson('/api/mobile/v1/me')->assertOk();

    $this->travel(14)->days();
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/mobile/v1/me')->assertUnauthorized();
});

it('menghapus token yang sudah sehari kedaluwarsa setiap malam', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'sanctum:prune-expired'));

    expect((string) $event->command)->toContain('--hours=24')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('menolak token member yang sudah dihapus', function (): void {
    $member = MobileAccount::member();
    $token = MobileAccount::token($member);
    $member->delete();

    $this->withToken($token)->getJson('/api/mobile/v1/me')->assertUnauthorized();
});

it('tidak menerima sesi situs sebagai pengganti token', function (): void {
    $this->actingAs(MobileAccount::member(), 'member')
        ->getJson('/api/mobile/v1/me')
        ->assertUnauthorized();
});

it('logout menghapus token perangkat ini saja', function (): void {
    $member = MobileAccount::member();
    $token = MobileAccount::token($member);
    $other = MobileAccount::token($member, MobileAccount::OTHER_DEVICE);

    $this->withToken($token)->postJson('/api/mobile/v1/auth/logout')
        ->assertOk()
        ->assertExactJson(['data' => null, 'meta' => []]);

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/mobile/v1/me')->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($other)->getJson('/api/mobile/v1/me')->assertOk();
});

it('membatasi lima percobaan login per menit untuk satu email dari satu IP', function (): void {
    MobileAccount::member();

    foreach (range(1, 5) as $attempt) {
        mobileLogin(MobileAccount::EMAIL, 'salah-'.$attempt)->assertUnauthorized();
    }

    mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD)
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMITED')
        ->assertHeader('Retry-After');

    // Email lain dari IP yang sama belum terkena batas per email.
    mobileLogin('lain@example.test', 'salah')->assertUnauthorized();
});

it('mewajibkan device_id dengan format yang benar', function (string $device): void {
    MobileAccount::member();

    mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD, $device)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['fields' => ['device_id']]]);
})->with(['kosong' => [''], 'terlalu pendek' => ['abc'], 'karakter lain' => ['perangkat saya/1']]);

it('mengirim Cache-Control no-store di jawaban akun, juga galatnya', function (): void {
    $member = MobileAccount::member();

    expect(mobileLogin(MobileAccount::EMAIL, MobileAccount::PASSWORD)->headers->get('Cache-Control'))->toBe('no-store, private')
        ->and(mobileLogin(MobileAccount::EMAIL, 'salah')->headers->get('Cache-Control'))->toBe('no-store, private')
        ->and($this->withToken(MobileAccount::token($member, 'perangkat-ketiga'))->getJson('/api/mobile/v1/me')->headers->get('Cache-Control'))
        ->toBe('no-store, private');
});

// Ditemukan saat uji staging 1 Desember 2026: token ditolak sebelum middleware akun berjalan.
it('mengirim Cache-Control no-store juga saat token tidak ada atau tidak sah', function (): void {
    app('auth')->forgetGuards();
    $this->getJson('/api/mobile/v1/me')
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private');

    app('auth')->forgetGuards();
    $this->withToken('1|tokenpalsu')->patchJson('/api/mobile/v1/me', ['first_name' => 'Rina'])
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private');
});
