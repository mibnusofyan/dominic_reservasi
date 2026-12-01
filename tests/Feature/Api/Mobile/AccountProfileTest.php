<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\GoogleSignIn;
use App\Domain\Member\Member;
use App\Domain\Member\MemberSocialAccount;
use App\Domain\Promotion\LoyaltyTier;
use App\Notifications\MemberEmailCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\MobileAccount;

/*
 * Profil, negara, diskon tamu berulang, dan verifikasi email API mobile (docs/mobile/KONTRAK-API.md §4.2, §4.4.6, dan
 * §4.4.8).
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    $this->withHeader('Accept-Language', 'id');
    MobileAccount::countries();
    Notification::fake();
});

/**
 * @param  array<string, mixed>  $body
 */
function mobilePatchMe(Member $member, array $body): TestResponse
{
    return test()->withToken(MobileAccount::token($member))->patchJson('/api/mobile/v1/me', $body);
}

it('menampilkan profil member yang masuk tanpa data rahasia', function (): void {
    $member = MobileAccount::member(['legacy_password' => md5('lama')]);
    MemberSocialAccount::query()->create(['member_id' => $member->id, 'provider' => GoogleSignIn::PROVIDER, 'provider_user_id' => '1098']);

    $this->withToken(MobileAccount::token($member))->getJson('/api/mobile/v1/me')
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => MobileAccount::MEMBER_ID,
            'email' => MobileAccount::EMAIL,
            'email_verified' => true,
            'first_name' => 'Rina',
            'last_name' => 'Wulandari',
            'phone' => '0812-3456-7890',
            'country' => ['id' => 100, 'iso2' => 'ID', 'name' => 'Indonesia', 'phone_code' => '+62'],
            'accepts_marketing' => true,
            'has_password' => true,
            'google_linked' => true,
            'member_since' => '2026-10-01',
        ], 'meta' => []]);
});

it('mengubah hanya isian yang dikirim', function (): void {
    $member = MobileAccount::member();

    mobilePatchMe($member, ['first_name' => '  Rini  ', 'country_id' => '192', 'accepts_marketing' => false])
        ->assertOk()
        ->assertJsonPath('data.first_name', 'Rini')
        ->assertJsonPath('data.last_name', 'Wulandari')
        ->assertJsonPath('data.phone', '0812-3456-7890')
        ->assertJsonPath('data.country.iso2', 'SG')
        ->assertJsonPath('data.accepts_marketing', false);

    $member->refresh();
    expect([$member->first_name, $member->last_name, $member->country_id, $member->accepts_marketing])
        ->toBe(['Rini', 'Wulandari', 192, false]);
});

it('mengosongkan nama belakang dan telepon dengan isian kosong', function (mixed $empty): void {
    $member = MobileAccount::member();

    mobilePatchMe($member, ['last_name' => $empty, 'phone' => $empty])
        ->assertOk()
        ->assertJsonPath('data.last_name', null)
        ->assertJsonPath('data.phone', null);
})->with(['string kosong' => [''], 'spasi' => ['   '], 'null' => [null]]);

it('tidak mengosongkan nama depan dan negara', function (string $field): void {
    $member = MobileAccount::member();

    mobilePatchMe($member, [$field => ''])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with(['first_name', 'country_id']);

it('mengabaikan email dan isian lain yang tidak bisa diubah dari aplikasi', function (): void {
    $member = MobileAccount::member();

    mobilePatchMe($member, ['email' => 'baru@example.test', 'id' => 99, 'password' => 'diam-diam-1', 'first_name' => 'Rina'])
        ->assertOk()
        ->assertJsonPath('data.email', MobileAccount::EMAIL)
        ->assertJsonPath('data.id', MobileAccount::MEMBER_ID);

    expect($member->refresh()->email)->toBe(MobileAccount::EMAIL);
});

it('menerima telepon profil sesuai aturan profil situs', function (string $phone, bool $accepted): void {
    $member = MobileAccount::member();
    $response = mobilePatchMe($member, ['phone' => $phone]);

    $accepted
        ? $response->assertOk()->assertJsonPath('data.phone', $phone)
        : $response->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['phone']]]);
})->with([
    '10 digit' => ['0812345678', true],
    '11 digit' => ['08123456789', true],
    '19 digit' => ['0812345678901234567', true],
    '20 digit' => ['08123456789012345678', true],
    '21 digit' => ['081234567890123456789', false],
    '6 digit' => ['081234', false],
]);

it('endpoint profil membutuhkan token', function (string $method, string $path): void {
    $this->json($method, $path)->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
})->with([
    ['GET', '/api/mobile/v1/me'],
    ['PATCH', '/api/mobile/v1/me'],
    ['GET', '/api/mobile/v1/me/loyalty'],
    ['POST', '/api/mobile/v1/me/email/verification'],
    ['POST', '/api/mobile/v1/me/email/verify'],
    ['POST', '/api/mobile/v1/auth/logout'],
]);

it('menampilkan negara urut nama dengan Indonesia sebagai pilihan awal', function (): void {
    $response = $this->getJson('/api/mobile/v1/countries')
        ->assertOk()
        ->assertJsonPath('meta.default_country_id', 100)
        ->assertJsonPath('data.0', ['id' => 100, 'iso2' => 'ID', 'name' => 'Indonesia', 'phone_code' => '+62']);

    expect(collect($response->json('data'))->pluck('name')->all())->toBe(['Indonesia', 'Singapore', 'United States'])
        ->and($response->headers->get('Cache-Control'))->not->toContain('no-store');
});

it('menghitung diskon tamu berulang seperti quote booking', function (int $stays, ?int $tier, ?int $next, ?int $remaining): void {
    $hotel = Hotel::factory()->create();
    $member = MobileAccount::member();
    LoyaltyTier::query()->create(['min_paid_stays' => 3, 'discount_percent' => 5, 'max_discount' => null, 'is_active' => true]);
    LoyaltyTier::query()->create(['min_paid_stays' => 5, 'discount_percent' => 10, 'max_discount' => 500_000, 'is_active' => true]);
    LoyaltyTier::query()->create(['min_paid_stays' => 4, 'discount_percent' => 7, 'max_discount' => null, 'is_active' => false]);

    if ($stays > 0) {
        pastPaidStays($member, roomFor($hotel), $stays);
    }

    // Booking yang belum check-out dan yang tidak lunas tidak dihitung.
    bookNights(roomFor($hotel), [today()->addDays(3)->toDateString()], 1, BookingStatus::Paid, member: $member);
    bookNights(roomFor($hotel), [today()->subDays(400)->toDateString()], 1, BookingStatus::Cancelled, member: $member);

    $response = $this->withToken(MobileAccount::token($member))->getJson('/api/mobile/v1/me/loyalty')
        ->assertOk()
        ->assertJsonPath('data.paid_stays', $stays)
        ->assertJsonPath('data.tier.min_paid_stays', $tier)
        ->assertJsonPath('data.next_tier.min_paid_stays', $next)
        ->assertJsonPath('data.stays_to_next_tier', $remaining);

    if ($next === 5) {
        $response->assertJsonPath('data.next_tier', ['min_paid_stays' => 5, 'discount_percent' => 10, 'max_discount' => 500_000]);
    }
})->with([
    'belum pernah menginap' => [0, null, 3, 3],
    'tingkat pertama' => [3, 3, 5, 2],
    'tingkat tertinggi' => [6, 5, null, null],
]);

it('memverifikasi email member dengan kode', function (): void {
    $member = MobileAccount::member(['email_verified_at' => null]);
    $token = MobileAccount::token($member);

    $this->withToken($token)->postJson('/api/mobile/v1/me/email/verification')
        ->assertStatus(202)
        ->assertJsonPath('data.email', MobileAccount::EMAIL)
        ->assertJsonPath('data.expires_at', '2026-11-30T09:30:00+07:00');

    $code = MobileAccount::sentCode($member, AuthCodePurpose::VerifyEmail);
    Notification::assertSentTo($member, MemberEmailCode::class, fn (MemberEmailCode $notification): bool => $notification->toMail($member)->subject === 'Kode verifikasi email');

    $this->withToken($token)->postJson('/api/mobile/v1/me/email/verify', ['code' => MobileAccount::wrongCode($code)])
        ->assertJsonPath('error.code', 'CODE_INVALID');
    $this->withToken($token)->postJson('/api/mobile/v1/me/email/verify', ['code' => $code])
        ->assertOk()
        ->assertJsonPath('data.email_verified', true);

    expect($member->refresh()->hasVerifiedEmail())->toBeTrue();
});

it('menolak meminta kode verifikasi untuk email yang sudah terverifikasi', function (): void {
    $member = MobileAccount::member();

    $this->withToken(MobileAccount::token($member))->postJson('/api/mobile/v1/me/email/verification')
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'EMAIL_ALREADY_VERIFIED');

    Notification::assertNothingSent();
});

it('menolak meminta kode verifikasi untuk member tanpa email', function (): void {
    $member = MobileAccount::member(['email' => null, 'email_verified_at' => null]);

    $this->withToken(MobileAccount::token($member))->postJson('/api/mobile/v1/me/email/verification')
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['fields' => ['email']]]);
});

it('menerapkan jeda 60 detik untuk kode verifikasi email', function (): void {
    $member = MobileAccount::member(['email_verified_at' => null]);
    $token = MobileAccount::token($member);

    $this->withToken($token)->postJson('/api/mobile/v1/me/email/verification')->assertStatus(202);
    $this->withToken($token)->postJson('/api/mobile/v1/me/email/verification')->assertTooManyRequests();
});

// Ditemukan saat uji staging 1 Desember 2026: firewall host staging menolak PATCH dan PUT sebelum sampai ke Laravel, jadi
// aplikasi mengirimnya sebagai POST dengan X-HTTP-Method-Override (KONTRAK-API.md §1.1), seperti form situs memakai _method.
it('menerima PATCH dan PUT yang dikirim sebagai POST dengan X-HTTP-Method-Override', function (): void {
    $member = MobileAccount::member();
    $token = MobileAccount::token($member);

    $this->withToken($token)
        ->postJson('/api/mobile/v1/me', ['phone' => '0812 9999 0000'], ['X-HTTP-Method-Override' => 'PATCH'])
        ->assertOk()
        ->assertJsonPath('data.phone', '0812 9999 0000');

    app('auth')->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/mobile/v1/me/password', [
            'current_password' => MobileAccount::PASSWORD,
            'password' => 'password-baru-1',
            'password_confirmation' => 'password-baru-1',
        ], ['X-HTTP-Method-Override' => 'PUT'])
        ->assertOk()
        ->assertJsonPath('data.has_password', true);

    // Tanpa header, POST ke alamat itu tetap metode yang salah.
    app('auth')->forgetGuards();
    $this->withToken($token)->postJson('/api/mobile/v1/me', ['first_name' => 'Rina'])
        ->assertStatus(405)
        ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');

    expect($member->refresh()->phone)->toBe('0812 9999 0000');
});
