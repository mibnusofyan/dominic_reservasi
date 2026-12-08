<?php

declare(strict_types=1);

use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\GoogleSignIn;
use App\Domain\Member\Member;
use App\Domain\Member\MemberSocialAccount;
use Carbon\CarbonImmutable;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\MobileAccount;

/*
 * Login Google API mobile (docs/mobile/KONTRAK-API.md §4.4.2): ID token diperiksa dengan kunci publik Google tiruan, lalu
 * member ditentukan GoogleSignIn seperti login Google situs.
 */

const GOOGLE_CLIENT = 'web-client.apps.googleusercontent.com';
const GOOGLE_CERTS = 'https://www.googleapis.com/oauth2/v3/certs';

/**
 * Dua pasang kunci RSA tes, dibuat sekali per proses. Konfigurasi OpenSSL minimal ditulis sendiri, karena PHP di Windows
 * tidak selalu punya openssl.cnf.
 *
 * @return array<string, array{pem: string, n: string, e: string}>
 */
function googleTestKeys(): array
{
    static $keys = null;

    if ($keys !== null) {
        return $keys;
    }

    $config = (string) tempnam(sys_get_temp_dir(), 'ossl');
    file_put_contents($config, "[req]\ndistinguished_name = dn\n[dn]\n");
    $base64url = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    $make = static function () use ($config, $base64url): array {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config]);
        openssl_pkey_export($key, $pem, null, ['config' => $config]);
        $rsa = openssl_pkey_get_details($key)['rsa'];

        return ['pem' => $pem, 'n' => $base64url($rsa['n']), 'e' => $base64url($rsa['e'])];
    };

    $keys = ['satu' => $make(), 'dua' => $make()];
    unlink($config);

    return $keys;
}

/**
 * @return array<string, string>
 */
function googleJwk(string $kid, string $key = 'satu'): array
{
    return ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $kid, 'n' => googleTestKeys()[$key]['n'], 'e' => googleTestKeys()[$key]['e']];
}

/**
 * @param  array<string, mixed>  $claims
 */
function googleIdToken(array $claims = [], string $kid = 'kunci-1', string $key = 'satu'): string
{
    return JWT::encode([
        'iss' => 'https://accounts.google.com',
        'aud' => GOOGLE_CLIENT,
        'azp' => 'android-client.apps.googleusercontent.com',
        'sub' => '109876543210',
        'email' => 'budi@gmail.test',
        'email_verified' => true,
        'name' => 'Budi Santoso',
        'given_name' => 'Budi',
        'family_name' => 'Santoso',
        'picture' => 'https://lh3.googleusercontent.com/a/foto-budi',
        'iat' => now()->getTimestamp(),
        'exp' => now()->addHour()->getTimestamp(),
        ...$claims,
    ], googleTestKeys()[$key]['pem'], 'RS256', $kid);
}

function googleLogin(string $idToken): TestResponse
{
    return test()->postJson('/api/mobile/v1/auth/google', ['id_token' => $idToken, 'device_id' => MobileAccount::DEVICE]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    $this->withHeader('Accept-Language', 'id');
    MobileAccount::countries();
    config(['mobile.google.client_ids' => [GOOGLE_CLIENT]]);

    // Jawaban kunci Google bisa diganti tes lewat $this->googleCerts; Http::fake kedua tidak menimpa yang pertama.
    $this->googleCerts = static fn () => Http::response(['keys' => [googleJwk('kunci-1')]], 200, ['Cache-Control' => 'public, max-age=21600']);
    Http::fake([GOOGLE_CERTS => fn () => ($this->googleCerts)()]);
});

it('membuat member baru untuk akun Google yang belum dikenal, seperti situs', function (): void {
    googleLogin(googleIdToken())
        ->assertCreated()
        ->assertJsonPath('meta.new_member', true)
        ->assertJsonPath('data.member.email', 'budi@gmail.test')
        ->assertJsonPath('data.member.first_name', 'Budi')
        ->assertJsonPath('data.member.last_name', 'Santoso')
        ->assertJsonPath('data.member.email_verified', true)
        ->assertJsonPath('data.member.has_password', false)
        ->assertJsonPath('data.member.google_linked', true)
        ->assertJsonPath('data.member.country', null)
        ->assertJsonPath('data.member.accepts_marketing', false);

    $member = Member::query()->where('email', 'budi@gmail.test')->sole();
    expect($member->socialAccounts()->sole()->provider_user_id)->toBe('109876543210');
});

it('memasukkan member yang akun Googlenya sudah tertaut', function (): void {
    $member = MobileAccount::member();
    MemberSocialAccount::query()->create(['member_id' => $member->id, 'provider' => GoogleSignIn::PROVIDER, 'provider_user_id' => '109876543210']);

    // Email di akun Google boleh berbeda: ID Google yang tertaut yang menentukan.
    googleLogin(googleIdToken(['email' => 'nama-lain@gmail.test']))
        ->assertOk()
        ->assertJsonPath('meta.new_member', false)
        ->assertJsonPath('data.member.id', $member->id)
        ->assertJsonPath('data.member.has_password', true);

    expect(Member::query()->count())->toBe(1);
});

it('menautkan akun Google ke member dengan email sama dan menghapus password yang belum terbukti', function (): void {
    $member = MobileAccount::member(['email' => 'budi@gmail.test', 'email_verified_at' => null]);

    googleLogin(googleIdToken())
        ->assertOk()
        ->assertJsonPath('meta.new_member', false)
        ->assertJsonPath('data.member.id', $member->id)
        ->assertJsonPath('data.member.email_verified', true)
        ->assertJsonPath('data.member.has_password', false)
        ->assertJsonPath('data.member.google_linked', true);
});

it('menolak email Google yang belum diverifikasi Google bila belum tertaut', function (): void {
    googleLogin(googleIdToken(['email_verified' => false]))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'GOOGLE_EMAIL_UNVERIFIED');

    expect(Member::query()->count())->toBe(0);
});

it('menolak akun Google yang tertaut ke member yang sudah dihapus', function (): void {
    $member = MobileAccount::member();
    MemberSocialAccount::query()->create(['member_id' => $member->id, 'provider' => GoogleSignIn::PROVIDER, 'provider_user_id' => '109876543210']);
    $member->delete();

    googleLogin(googleIdToken())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'ACCOUNT_UNAVAILABLE');
});

it('membuat member baru tanpa riwayat bila akun Google itu dihapus pemiliknya lewat DELETE /me (M-11)', function (): void {
    Notification::fake();
    $member = MobileAccount::member(['email' => 'budi@gmail.test', 'password' => null]);
    MemberSocialAccount::query()->create(['member_id' => $member->id, 'provider' => GoogleSignIn::PROVIDER, 'provider_user_id' => '109876543210']);
    $token = MobileAccount::token($member);
    $this->withToken($token)->postJson('/api/mobile/v1/me/deletion-code')->assertStatus(202);
    $this->withToken($token)
        ->postJson('/api/mobile/v1/me', ['code' => MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount)], ['X-HTTP-Method-Override' => 'DELETE'])
        ->assertOk();

    app('auth')->forgetGuards();
    $this->withoutToken();
    googleLogin(googleIdToken())
        ->assertCreated()
        ->assertJsonPath('meta.new_member', true)
        ->assertJsonPath('data.member.email', 'budi@gmail.test')
        ->assertJsonPath('data.member.first_name', 'Budi');

    $fresh = Member::query()->sole();
    expect($fresh->id)->not->toBe($member->id)
        ->and($fresh->socialAccounts()->sole()->provider_user_id)->toBe('109876543210');
});

it('menolak ID token yang tidak sah', function (Closure $token): void {
    googleLogin($token())
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'GOOGLE_TOKEN_INVALID')
        ->assertJsonPath('error.message', 'Masuk lewat Google tidak berhasil. Coba lagi.');

    expect(Member::query()->count())->toBe(0);
})->with([
    'tanda tangan kunci lain' => [fn (): string => googleIdToken(key: 'dua')],
    'untuk aplikasi lain' => [fn (): string => googleIdToken(['aud' => 'aplikasi-lain.apps.googleusercontent.com'])],
    'penerbit lain' => [fn (): string => googleIdToken(['iss' => 'https://penerbit.example.test'])],
    'kedaluwarsa lewat toleransi' => [fn (): string => googleIdToken(['exp' => now()->subSeconds(61)->getTimestamp()])],
    'tanpa sub' => [fn (): string => googleIdToken(['sub' => ''])],
    'bukan JWT' => [fn (): string => 'bukan-token'],
]);

it('menerima token yang baru kedaluwarsa dalam toleransi 60 detik', function (): void {
    googleLogin(googleIdToken(['exp' => now()->subSeconds(30)->getTimestamp()]))->assertCreated();
});

it('mengambil ulang kunci Google bila kid belum dikenal, paling sering sekali per menit', function (): void {
    // Kunci lama sudah di cache; Google kini menandatangani dengan kunci baru.
    googleLogin(googleIdToken())->assertCreated();
    $this->googleCerts = static fn () => Http::response(['keys' => [googleJwk('kunci-1'), googleJwk('kunci-2', 'dua')]], 200, ['Cache-Control' => 'max-age=21600']);

    googleLogin(googleIdToken(['sub' => '200000000002', 'email' => 'sari@gmail.test'], 'kunci-2', 'dua'))->assertCreated();
    Http::assertSentCount(2);

    // kid yang tidak dikenal lagi dalam menit yang sama tidak memicu pengambilan ulang.
    googleLogin(googleIdToken(['sub' => '300000000003'], 'kunci-3', 'dua'))->assertUnauthorized();
    Http::assertSentCount(2);
});

it('menjawab 502 bila kunci publik Google tidak bisa diambil', function (): void {
    $this->googleCerts = static fn () => Http::response('galat', 500);

    googleLogin(googleIdToken())
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'PROVIDER_UNAVAILABLE');
});

it('menjawab 503 bila client ID Google belum diatur', function (): void {
    config(['mobile.google.client_ids' => []]);

    googleLogin(googleIdToken())
        ->assertServiceUnavailable()
        ->assertJsonPath('error.code', 'SERVICE_UNAVAILABLE');

    Http::assertNothingSent();
});
