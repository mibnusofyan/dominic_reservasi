<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\GoogleSignIn;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCode;
use App\Domain\Member\MemberAuthCodes;
use App\Domain\Member\MemberSocialAccount;
use App\Domain\Member\ReviewStatus;
use App\Domain\Payment\Payment;
use App\Domain\Staff\Staff;
use App\Notifications\MemberAccountDeleted;
use App\Notifications\MemberEmailCode;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\MobileAccount;

/*
 * Hapus akun API mobile (keputusan M-11; docs/mobile/KONTRAK-API.md §7): DELETE /me dan POST /me/deletion-code. Kasus uji
 * dipilih dengan partisi ekuivalen (password benar atau salah, akun dengan atau tanpa password, status booking) dan analisis
 * nilai batas (batas bayar, tanggal check-out, masa berlaku dan jeda kode, jumlah percobaan, panjang kode). Waktu dibekukan
 * 30 November 2026 09.00 WIB.
 */

const DELETION_BLOCKED_ID = 'Akun belum bisa dihapus karena masih ada booking yang menunggu pembayaran atau belum selesai menginap.';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    $this->withHeader('Accept-Language', 'id');
    MobileAccount::countries();
    Notification::fake();
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->room = roomFor($this->hotel);
});

/**
 * DELETE /me seperti dikirim aplikasi: POST dengan X-HTTP-Method-Override (KONTRAK-API.md §1.1).
 *
 * @param  array<string, mixed>  $body
 */
function deletionRequest(string $token, array $body): TestResponse
{
    return test()->withToken($token)->postJson('/api/mobile/v1/me', $body, ['X-HTTP-Method-Override' => 'DELETE']);
}

function deletionCodeRequest(string $token): TestResponse
{
    return test()->withToken($token)->postJson('/api/mobile/v1/me/deletion-code');
}

/**
 * Booking satu malam milik member, dengan tanggal check-in, status, dan batas bayar tertentu.
 */
function deletionBooking(Room $room, Member $member, BookingStatus $status, string $checkIn, ?CarbonImmutable $expiresAt = null): Booking
{
    $booking = bookNights($room, [$checkIn], 1, $status, member: $member);
    $booking->forceFill(['expires_at' => $expiresAt])->save();

    return $booking;
}

function deletionTrashed(Member $member): bool
{
    return Member::withTrashed()->findOrFail($member->id)->trashed();
}

it('membutuhkan token, dan jawabannya tidak boleh disimpan cache', function (): void {
    $this->postJson('/api/mobile/v1/me', ['password' => MobileAccount::PASSWORD], ['X-HTTP-Method-Override' => 'DELETE'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson('/api/mobile/v1/me/deletion-code')
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('menghapus akun dengan password: data pribadi dihapus, booking dan pembayarannya tetap', function (): void {
    $member = MobileAccount::member(['avatar_url' => 'https://lh3.googleusercontent.com/a/foto-rina', 'remember_token' => 'token-lama']);
    $token = MobileAccount::token($member);
    MobileAccount::token($member, MobileAccount::OTHER_DEVICE);
    MemberSocialAccount::query()->create(['member_id' => $member->id, 'provider' => GoogleSignIn::PROVIDER, 'provider_user_id' => '109876543210']);
    app(MemberAuthCodes::class)->send(AuthCodePurpose::ResetPassword, $member);
    DB::table('member_password_reset_tokens')->insert(['email' => MobileAccount::EMAIL, 'token' => 'hash-tautan-situs', 'created_at' => now()]);
    DB::table('api_idempotency_keys')->insert([
        'member_id' => $member->id, 'key' => '0b9f3c1e-6a2d-4e8f-9c7b-1d2e3f4a5b6c', 'endpoint' => 'POST mobile.bookings.store',
        'request_hash' => str_repeat('a', 64), 'state' => 'done', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $stay = deletionBooking($this->room, $member, BookingStatus::Paid, '2026-10-10');
    $stay->forceFill(['guest_name' => 'Rina Wulandari', 'guest_email' => MobileAccount::EMAIL, 'guest_phone' => '0812-3456-7890'])->save();
    // Tagihan yang tidak dibayar sampai batas bayarnya lewat: booking kedaluwarsa, tidak menahan penghapusan.
    $payment = pendingDokuPayment($this->room, expiresAt: CarbonImmutable::now()->subHour(), member: $member);

    deletionRequest($token, ['password' => MobileAccount::PASSWORD])
        ->assertOk()
        ->assertExactJson(['data' => null, 'meta' => []])
        ->assertHeader('Cache-Control', 'no-store, private');

    $deleted = Member::withTrashed()->findOrFail($member->id);
    $personal = ['email', 'password', 'legacy_password', 'first_name', 'last_name', 'phone', 'country_id', 'avatar_url', 'email_verified_at', 'remember_token'];
    expect($deleted->trashed())->toBeTrue()
        ->and($deleted->only($personal))->toBe(array_fill_keys($personal, null))
        ->and($deleted->accepts_marketing)->toBeFalse()
        ->and(PersonalAccessToken::query()->count())->toBe(0)
        ->and(MemberSocialAccount::query()->count())->toBe(0)
        ->and(MemberAuthCode::query()->count())->toBe(0)
        ->and(DB::table('member_password_reset_tokens')->count())->toBe(0)
        ->and(DB::table('api_idempotency_keys')->count())->toBe(0);

    expect(Booking::query()->where('member_id', $member->id)->count())->toBe(2)
        ->and($stay->refresh()->only(['status', 'guest_name', 'guest_email', 'guest_phone']))
        ->toBe(['status' => BookingStatus::Paid, 'guest_name' => 'Rina Wulandari', 'guest_email' => MobileAccount::EMAIL, 'guest_phone' => '0812-3456-7890'])
        ->and(Payment::query()->whereKey($payment->id)->exists())->toBeTrue();

    // Pemberitahuan ke alamat lama, dalam bahasa permintaan.
    Notification::assertSentOnDemand(
        MemberAccountDeleted::class,
        fn (MemberAccountDeleted $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === MobileAccount::EMAIL
            && $notification->locale === 'id',
    );
});

it('setelah akun dihapus, token lama ditolak dan email serta password lama tidak bisa dipakai masuk', function (): void {
    $member = MobileAccount::member();
    $token = MobileAccount::token($member);
    $other = MobileAccount::token($member, MobileAccount::OTHER_DEVICE);

    deletionRequest($token, ['password' => MobileAccount::PASSWORD])->assertOk();

    foreach ([$token, $other] as $old) {
        app('auth')->forgetGuards();
        $this->withToken($old)->getJson('/api/mobile/v1/me')->assertUnauthorized();
    }

    app('auth')->forgetGuards();
    $this->withoutToken()
        ->postJson('/api/mobile/v1/auth/login', ['email' => MobileAccount::EMAIL, 'password' => MobileAccount::PASSWORD, 'device_id' => MobileAccount::DEVICE])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
});

it('setelah akun dihapus, member tidak bisa masuk ke situs hotel', function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $member = MobileAccount::member();

    deletionRequest(MobileAccount::token($member), ['password' => MobileAccount::PASSWORD])->assertOk();

    $this->post('http://satu.dominicgroups.test/login', ['email' => MobileAccount::EMAIL, 'password' => MobileAccount::PASSWORD])
        ->assertSessionHasErrors(['email' => 'Email atau password salah.']);
    $this->assertGuest('member');
});

it('email akun yang dihapus bisa mendaftar lagi sebagai akun baru tanpa riwayat', function (): void {
    $member = MobileAccount::member();
    deletionBooking($this->room, $member, BookingStatus::Paid, '2026-10-10');
    deletionRequest(MobileAccount::token($member), ['password' => MobileAccount::PASSWORD])->assertOk();

    app('auth')->forgetGuards();
    $this->withoutToken()->postJson('/api/mobile/v1/auth/register', [
        'first_name' => 'Rina', 'email' => MobileAccount::EMAIL, 'country_id' => 100,
        'password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1', 'privacy' => true,
    ])->assertStatus(202);
    $fresh = Member::query()->where('email', MobileAccount::EMAIL)->sole();
    $this->postJson('/api/mobile/v1/auth/register/verify', [
        'email' => MobileAccount::EMAIL,
        'code' => MobileAccount::sentCode($fresh, AuthCodePurpose::Register),
        'device_id' => MobileAccount::DEVICE,
    ])->assertCreated();

    expect($fresh->id)->not->toBe($member->id)
        ->and(Booking::query()->where('member_id', $fresh->id)->count())->toBe(0)
        ->and(Booking::query()->where('member_id', $member->id)->count())->toBe(1);
});

it('ulasan dari akun yang dihapus tetap tampil dengan nama Tamu', function (): void {
    $member = MobileAccount::member();
    reviewFor($this->room, 5, ReviewStatus::Published, ['comment' => 'Kamar bersih.', 'published_at' => now()->subDays(5)], $member);
    $reviews = '/api/mobile/v1/hotels/'.$this->hotel->id.'/reviews';
    $this->getJson($reviews)->assertJsonPath('data.0.reviewer_name', 'Rina W.');

    deletionRequest(MobileAccount::token($member), ['password' => MobileAccount::PASSWORD])->assertOk();

    $this->withoutToken()->getJson($reviews)
        ->assertOk()
        ->assertJsonPath('data.0.reviewer_name', 'Tamu')
        ->assertJsonPath('data.0.comment', 'Kamar bersih.');
});

it('menerima password MD5 dari sistem lama', function (): void {
    $member = MobileAccount::member(['password' => null, 'legacy_password' => md5('sandi-lama')]);

    deletionRequest(MobileAccount::token($member), ['password' => 'sandi-lama'])->assertOk();

    expect(deletionTrashed($member))->toBeTrue();
});

it('menolak password yang salah tanpa menghapus apa pun', function (): void {
    $member = MobileAccount::member();

    deletionRequest(MobileAccount::token($member), ['password' => 'password-salah'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonPath('error.fields.password.0', 'Password salah.');

    expect(deletionTrashed($member))->toBeFalse()
        ->and(PersonalAccessToken::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

it('akun berpassword harus mengirim password atau kode', function (array $body): void {
    $member = MobileAccount::member();

    deletionRequest(MobileAccount::token($member), $body)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['fields' => ['password']]]);

    expect(deletionTrashed($member))->toBeFalse();
})->with([
    'tanpa isian' => [[]],
    'password kosong' => [['password' => '']],
    'kode kosong' => [['code' => '   ']],
]);

it('menolak hapus akun selama ada booking aktif', function (BookingStatus $status, string $checkIn, ?string $expiresAt): void {
    $member = MobileAccount::member();
    $booking = deletionBooking($this->room, $member, $status, $checkIn, $expiresAt === null ? null : CarbonImmutable::parse($expiresAt));

    deletionRequest(MobileAccount::token($member), ['password' => MobileAccount::PASSWORD])
        ->assertStatus(409)
        ->assertExactJson(['error' => [
            'code' => 'ACCOUNT_HAS_ACTIVE_BOOKINGS',
            'message' => DELETION_BLOCKED_ID,
            'booking_codes' => [$booking->code],
        ]]);

    expect(deletionTrashed($member))->toBeFalse()
        ->and(PersonalAccessToken::query()->count())->toBe(1);
    Notification::assertNothingSent();
})->with([
    'menunggu bayar, batas bayar 1 detik lagi' => [BookingStatus::Pending, '2026-12-10', '2026-11-30 09:00:01'],
    'lunas, check-out hari ini' => [BookingStatus::Paid, '2026-11-29', null],
    'lunas, sedang menginap' => [BookingStatus::Paid, '2026-11-30', null],
    'lunas, menginap bulan depan' => [BookingStatus::Paid, '2026-12-20', null],
]);

it('menghapus akun bila bookingnya sudah tidak aktif', function (BookingStatus $status, string $checkIn, ?string $expiresAt): void {
    $member = MobileAccount::member();
    deletionBooking($this->room, $member, $status, $checkIn, $expiresAt === null ? null : CarbonImmutable::parse($expiresAt));

    deletionRequest(MobileAccount::token($member), ['password' => MobileAccount::PASSWORD])->assertOk();

    expect(deletionTrashed($member))->toBeTrue()
        ->and(Booking::query()->where('member_id', $member->id)->count())->toBe(1);
})->with([
    'menunggu bayar, batas bayar tepat sekarang' => [BookingStatus::Pending, '2026-12-10', '2026-11-30 09:00:00'],
    'lunas, check-out kemarin' => [BookingStatus::Paid, '2026-11-28', null],
    'kedaluwarsa' => [BookingStatus::Expired, '2026-12-10', '2026-11-30 08:00:00'],
    'gagal' => [BookingStatus::Failed, '2026-12-10', null],
    'dibatalkan' => [BookingStatus::Cancelled, '2026-12-10', null],
]);

it('menyebut semua booking aktif urut tanggal check-in, sebelum memeriksa password', function (): void {
    $member = MobileAccount::member();
    $later = deletionBooking($this->room, $member, BookingStatus::Paid, '2026-12-20');
    $sooner = deletionBooking($this->room, $member, BookingStatus::Pending, '2026-12-10', CarbonImmutable::now()->addMinutes(20));
    deletionBooking($this->room, $member, BookingStatus::Paid, '2026-10-10');

    deletionRequest(MobileAccount::token($member), ['password' => 'password-salah'])
        ->assertStatus(409)
        ->assertJsonPath('error.booking_codes', [$sooner->code, $later->code]);
});

it('booking aktif member lain tidak menahan penghapusan', function (): void {
    $member = MobileAccount::member();
    deletionBooking($this->room, Member::factory()->create(), BookingStatus::Paid, '2026-12-05');

    deletionRequest(MobileAccount::token($member), ['password' => MobileAccount::PASSWORD])->assertOk();

    expect(deletionTrashed($member))->toBeTrue();
});

it('menjawab dalam bahasa Inggris bila diminta', function (): void {
    $this->withHeader('Accept-Language', 'en');
    $member = MobileAccount::member();
    $token = MobileAccount::token($member);

    deletionRequest($token, ['password' => 'password-salah'])
        ->assertJsonPath('error.fields.password.0', 'The password is incorrect.');

    deletionBooking($this->room, $member, BookingStatus::Paid, '2026-12-05');
    deletionRequest($token, ['password' => MobileAccount::PASSWORD])
        ->assertStatus(409)
        ->assertJsonPath('error.message', 'Your account cannot be deleted yet because a booking is still awaiting payment or its stay has not ended.');
});

it('membatasi 5 percobaan per menit', function (): void {
    $member = MobileAccount::member();
    $token = MobileAccount::token($member);

    foreach (range(1, 5) as $attempt) {
        deletionRequest($token, ['password' => 'password-salah'])->assertUnprocessable();
    }

    deletionRequest($token, ['password' => MobileAccount::PASSWORD])
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMITED');
    expect(deletionTrashed($member))->toBeFalse();

    $this->travel(1)->minutes();
    deletionRequest($token, ['password' => MobileAccount::PASSWORD])->assertOk();
});

it('menghapus akun Google tanpa password dengan kode dari email', function (): void {
    $member = MobileAccount::member(['password' => null]);
    MemberSocialAccount::query()->create(['member_id' => $member->id, 'provider' => GoogleSignIn::PROVIDER, 'provider_user_id' => '109876543210']);
    $token = MobileAccount::token($member);

    deletionCodeRequest($token)
        ->assertStatus(202)
        ->assertExactJson(['data' => [
            'email' => MobileAccount::EMAIL,
            'expires_at' => '2026-11-30T09:30:00+07:00',
            'resend_available_at' => '2026-11-30T09:01:00+07:00',
        ], 'meta' => []])
        ->assertHeader('Cache-Control', 'no-store, private');
    Notification::assertSentTo($member, MemberEmailCode::class, fn (MemberEmailCode $notification): bool => $notification->purpose === AuthCodePurpose::DeleteAccount
        && $notification->locale === 'id');

    deletionRequest($token, ['code' => MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount)])
        ->assertOk()
        ->assertExactJson(['data' => null, 'meta' => []]);

    expect(deletionTrashed($member))->toBeTrue()
        ->and(MemberSocialAccount::query()->count())->toBe(0)
        ->and(MemberAuthCode::query()->count())->toBe(0);
});

it('akun berpassword juga boleh memakai kode dari email; passwordnya tidak diperiksa', function (): void {
    $member = MobileAccount::member();
    $token = MobileAccount::token($member);
    deletionCodeRequest($token)->assertStatus(202);

    deletionRequest($token, ['code' => MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount), 'password' => 'password-salah'])
        ->assertOk();

    expect(deletionTrashed($member))->toBeTrue();
});

it('akun tanpa password harus mengirim kode', function (array $body): void {
    $member = MobileAccount::member(['password' => null]);

    deletionRequest(MobileAccount::token($member), $body)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['fields' => ['code']]]);
})->with([
    'tanpa isian' => [[]],
    'dengan password' => [['password' => 'apa-saja']],
]);

it('memeriksa format kode', function (string $code): void {
    $member = MobileAccount::member(['password' => null]);

    deletionRequest(MobileAccount::token($member), ['code' => $code])
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.code.0', 'Kode terdiri dari 6 angka.');
})->with([
    '5 digit' => ['12345'],
    '7 digit' => ['1234567'],
    'ada huruf' => ['12a456'],
]);

it('menolak kode yang tidak pernah diminta', function (): void {
    $member = MobileAccount::member(['password' => null]);

    deletionRequest(MobileAccount::token($member), ['code' => '123456'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CODE_EXPIRED');
});

it('kode salah ke-1 sampai ke-4 dijawab CODE_INVALID, yang ke-5 membuat kode tidak berlaku', function (): void {
    $member = MobileAccount::member(['password' => null]);
    $token = MobileAccount::token($member);
    deletionCodeRequest($token)->assertStatus(202);
    $code = MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount);

    foreach (range(1, 4) as $attempt) {
        deletionRequest($token, ['code' => MobileAccount::wrongCode($code)])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'CODE_INVALID')
            ->assertJsonPath('error.fields.code.0', 'Kode salah.');
    }

    deletionRequest($token, ['code' => MobileAccount::wrongCode($code)])->assertJsonPath('error.code', 'CODE_EXPIRED');

    // Lewat batas 5 permintaan per menit, lalu kode yang benar pun tidak berlaku lagi.
    $this->travel(1)->minutes();
    deletionRequest($token, ['code' => $code])->assertJsonPath('error.code', 'CODE_EXPIRED');
    expect(deletionTrashed($member))->toBeFalse();
});

it('kode berlaku 30 menit', function (int $seconds, int $status, ?string $error): void {
    $member = MobileAccount::member(['password' => null]);
    $token = MobileAccount::token($member);
    deletionCodeRequest($token)->assertStatus(202);
    $code = MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount);

    $this->travel($seconds)->seconds();

    deletionRequest($token, ['code' => $code])
        ->assertStatus($status)
        ->assertJsonPath('error.code', $error);
})->with([
    '29 menit 59 detik' => [1799, 200, null],
    'tepat 30 menit' => [1800, 422, 'CODE_EXPIRED'],
]);

it('kode baru bisa diminta 60 detik setelah kode sebelumnya', function (): void {
    $member = MobileAccount::member(['password' => null]);
    $token = MobileAccount::token($member);
    deletionCodeRequest($token)->assertStatus(202);

    $this->travel(59)->seconds();
    deletionCodeRequest($token)
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMITED')
        ->assertHeader('Retry-After', '1');

    $this->travel(1)->seconds();
    deletionCodeRequest($token)->assertStatus(202);
    Notification::assertSentToTimes($member, MemberEmailCode::class, 2);

    deletionRequest($token, ['code' => MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount)])->assertOk();
});

it('tidak menerima kode untuk tujuan lain', function (): void {
    $member = MobileAccount::member(['password' => null, 'email_verified_at' => null]);
    $token = MobileAccount::token($member);
    $this->withToken($token)->postJson('/api/mobile/v1/me/email/verification')->assertStatus(202);

    deletionRequest($token, ['code' => MobileAccount::sentCode($member, AuthCodePurpose::VerifyEmail)])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'CODE_EXPIRED');

    expect(deletionTrashed($member))->toBeFalse();
});

it('tidak mengirim kode selama ada booking aktif', function (): void {
    $member = MobileAccount::member(['password' => null]);
    $booking = deletionBooking($this->room, $member, BookingStatus::Paid, '2026-12-05');

    deletionCodeRequest(MobileAccount::token($member))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'ACCOUNT_HAS_ACTIVE_BOOKINGS')
        ->assertJsonPath('error.booking_codes', [$booking->code]);

    Notification::assertNothingSent();
    expect(MemberAuthCode::query()->count())->toBe(0);
});

it('akun tanpa email tidak bisa meminta kode', function (): void {
    $member = MobileAccount::member(['email' => null, 'password' => null]);

    deletionCodeRequest(MobileAccount::token($member))
        ->assertUnprocessable()
        ->assertJsonPath('error.fields.email.0', 'Akun ini belum punya email. Tambahkan email lewat profil di situs.');

    Notification::assertNothingSent();
});

it('booking akun yang dihapus tetap ada di panel admin, dengan keterangan akun sudah dihapus', function (): void {
    $member = MobileAccount::member();
    $stay = deletionBooking($this->room, $member, BookingStatus::Paid, '2026-10-10');
    $stay->forceFill(['guest_name' => 'Rina Wulandari', 'guest_email' => MobileAccount::EMAIL, 'total' => 300_000])->save();

    deletionRequest(MobileAccount::token($member), ['password' => MobileAccount::PASSWORD])->assertOk();

    // Staf booking hotel itu, seperti di AdminBookingsTest.
    config(['tenancy.landing_hosts' => ['localhost']]);
    Permission::findOrCreate('bookings.manage', 'staff');
    Role::findOrCreate('staf-booking', 'staff')->syncPermissions(['bookings.manage']);
    $staff = Staff::factory()->create();
    $staff->assignRole('staf-booking');
    $staff->hotels()->attach($this->hotel);

    $this->withoutToken()->actingAs($staff, 'staff')->get('/admin/bookings')
        ->assertOk()
        ->assertSeeInOrder([$stay->code, 'Rina Wulandari', 'Lunas', 'Rp300.000']);
    $this->actingAs($staff, 'staff')->get('/admin/bookings/'.$stay->code)
        ->assertOk()
        ->assertSee('Rina Wulandari')
        ->assertSee(MobileAccount::EMAIL)
        ->assertSee('(akun sudah dihapus)');
});
