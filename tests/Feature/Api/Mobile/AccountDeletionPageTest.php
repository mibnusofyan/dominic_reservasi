<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Domain\Member\MemberAuthCode;
use App\Notifications\MemberAccountDeleted;
use App\Notifications\MemberEmailCode;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\MobileAccount;

/*
 * Halaman web hapus akun tanpa aplikasi (keputusan M-11; docs/mobile/KONTRAK-API.md §7.5), alamat yang didaftarkan di Play
 * Console: email, lalu kode dari email dan persetujuan, lalu akun dihapus seperti DELETE /me. Halaman tanpa sesi: kode email
 * menggantikan token CSRF, dan langkah email dijawab sama untuk semua email.
 */

const DELETE_PAGE = 'http://localhost/mobile/delete-account';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00'));
    $this->withHeader('Accept-Language', 'id');
    MobileAccount::countries();
    Notification::fake();
});

function deletePageCode(string $email = MobileAccount::EMAIL): TestResponse
{
    return test()->post(DELETE_PAGE, ['email' => $email]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function deletePageConfirm(string $code, array $overrides = []): TestResponse
{
    return test()->post(DELETE_PAGE.'/confirm', ['email' => MobileAccount::EMAIL, 'code' => $code, 'confirm' => '1', ...$overrides]);
}

function deletePageRoom(): Room
{
    return roomFor(Hotel::factory()->create(['name' => 'Hotel Satu', 'code' => 'DM']));
}

it('menjelaskan cara dan akibat menghapus akun, dengan form email', function (): void {
    $app = config('app.name');

    $this->get(DELETE_PAGE)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('<title>Hapus akun — '.$app.'</title>', false)
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertSeeInOrder([
            'Hapus akun '.$app,
            'Cara menghapus akun', 'buka Profil, lalu pilih Hapus Akun',
            'Data yang dihapus', 'Nama, email, nomor telepon, dan negara.',
            'Data yang tetap disimpan', 'Riwayat booking dan pembayaran',
            'Sebelum menghapus', 'belum selesai menginap',
        ])
        ->assertSee('<a href="/privacy-policy#7-berapa-lama-data-disimpan">kebijakan privasi</a>', false)
        ->assertSee('action="/mobile/delete-account"', false)
        ->assertSee('autocomplete="email"', false)
        ->assertDontSee('aria-invalid', false);
});

it('tidak ada selama API mobile dimatikan', function (): void {
    config(['mobile.enabled' => false]);
    MobileAccount::member();

    $this->get(DELETE_PAGE)->assertNotFound();
    deletePageCode()->assertNotFound();
    deletePageConfirm('123456')->assertNotFound();

    Notification::assertNothingSent();
});

it('mengirim kode ke email member lalu menampilkan langkah kode', function (): void {
    $member = MobileAccount::member();

    deletePageCode(' Rina@Example.test ')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('Masukkan kode')
        ->assertSee('Bila rina@example.test terdaftar sebagai member, kami sudah mengirim kode 6 digit ke email itu. Kode berlaku 30 menit.')
        ->assertSee('action="/mobile/delete-account/confirm"', false)
        ->assertSee('type="hidden" name="email" value="rina@example.test"', false)
        ->assertSee('autocomplete="one-time-code"', false)
        ->assertSee('Saya mengerti bahwa akun saya dihapus permanen dan tidak bisa dipulihkan.')
        ->assertDontSee('role="status"', false);

    Notification::assertSentTo($member, MemberEmailCode::class, fn (MemberEmailCode $notification): bool => $notification->purpose === AuthCodePurpose::DeleteAccount
        && $notification->locale === 'id');
});

it('menjawab sama untuk email yang tidak dipakai member, tanpa mengirim email', function (string $email): void {
    Member::factory()->create(['email' => 'dihapus@example.test'])->delete();

    deletePageCode($email)
        ->assertOk()
        ->assertSee('Bila '.$email.' terdaftar sebagai member, kami sudah mengirim kode 6 digit ke email itu.');

    Notification::assertNothingSent();
    // Baris pengganti, supaya jeda kirim ulang dan jawaban kodenya sama dengan email terdaftar.
    expect(MemberAuthCode::query()->where('email', $email)->whereNull('member_id')->count())->toBe(1);
})->with([
    'tidak terdaftar' => ['tidak-ada@example.test'],
    'akun sudah dihapus' => ['dihapus@example.test'],
]);

it('memeriksa email', function (string $email, int $status, ?string $error): void {
    $response = deletePageCode($email)->assertStatus($status);

    if ($error === null) {
        $response->assertSee('Masukkan kode')->assertDontSee('aria-invalid', false);
    } else {
        $response->assertSee('Kirim kode')
            ->assertSee('aria-invalid="true" aria-describedby="email-error"', false)
            ->assertSee($error);
    }

    Notification::assertNothingSent();
})->with([
    'kosong' => ['', 422, 'Email wajib diisi.'],
    'bukan email' => ['bukan-email', 422, 'Email harus berupa alamat email yang benar.'],
    '150 karakter' => [str_repeat('a', 60).'@'.str_repeat('b', 60).'.'.str_repeat('c', 23).'.test', 200, null],
    '151 karakter' => [str_repeat('a', 60).'@'.str_repeat('b', 60).'.'.str_repeat('c', 24).'.test', 422, 'Email paling banyak 150 karakter.'],
]);

it('selama jeda 60 detik, langsung ke langkah kode tanpa mengirim kode baru', function (): void {
    $member = MobileAccount::member();
    deletePageCode()->assertOk();

    $this->travel(59)->seconds();
    deletePageCode()
        ->assertOk()
        ->assertSee('Masukkan kode')
        ->assertSee('<p class="note" role="status">Kode baru bisa diminta lagi dalam 1 detik.</p>', false);
    Notification::assertSentToTimes($member, MemberEmailCode::class, 1);

    $this->travel(1)->seconds();
    deletePageCode()->assertOk()->assertDontSee('role="status"', false);
    Notification::assertSentToTimes($member, MemberEmailCode::class, 2);
});

it('menghapus akun setelah kode dan persetujuan benar, seperti DELETE /me', function (): void {
    $member = MobileAccount::member();
    MobileAccount::token($member);
    $stay = bookNights(deletePageRoom(), ['2026-10-10'], 1, BookingStatus::Paid, member: $member);
    deletePageCode()->assertOk();
    $code = MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount);

    deletePageConfirm($code)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('Akun sudah dihapus')
        ->assertSee('Akun Anda dan data profilnya sudah dihapus. Kami mengirim pemberitahuan ke email akun tersebut.')
        ->assertDontSee('<form', false);

    $deleted = Member::withTrashed()->findOrFail($member->id);
    expect($deleted->trashed())->toBeTrue()
        ->and($deleted->only(['email', 'password', 'first_name', 'last_name', 'phone']))
        ->toBe(['email' => null, 'password' => null, 'first_name' => null, 'last_name' => null, 'phone' => null])
        ->and(PersonalAccessToken::query()->count())->toBe(0)
        ->and(MemberAuthCode::query()->count())->toBe(0)
        ->and(Booking::query()->whereKey($stay->id)->value('member_id'))->toBe($member->id);
    Notification::assertSentOnDemand(
        MemberAccountDeleted::class,
        fn (MemberAccountDeleted $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === MobileAccount::EMAIL,
    );

    // Kodenya tidak bisa dipakai lagi.
    deletePageConfirm($code)->assertUnprocessable()->assertSee('Kode sudah tidak berlaku. Minta kode baru.');
});

it('meminta kode 6 angka dan centang persetujuan tanpa memakai percobaan kode', function (array $body, string $field, string $message): void {
    $member = MobileAccount::member();
    deletePageCode()->assertOk();
    $code = MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount);

    deletePageConfirm($code, $body)
        ->assertUnprocessable()
        ->assertSee('Masukkan kode')
        ->assertSee('aria-invalid="true" aria-describedby="'.$field.'-error"', false)
        ->assertSee($message);

    expect($member->refresh()->trashed())->toBeFalse()
        ->and(MemberAuthCode::query()->where('member_id', $member->id)->value('attempts'))->toBe(0);
})->with([
    'tanpa centang' => [['confirm' => null], 'confirm', 'Centang persetujuan untuk menghapus akun.'],
    'kode kosong' => [['code' => ''], 'code', 'Kode wajib diisi.'],
    'kode 5 angka' => [['code' => '12345'], 'code', 'Kode terdiri dari 6 angka.'],
    'kode 7 angka' => [['code' => '1234567'], 'code', 'Kode terdiri dari 6 angka.'],
    'kode dengan huruf' => [['code' => '12a456'], 'code', 'Kode terdiri dari 6 angka.'],
]);

it('kembali ke langkah email bila email di langkah kode tidak sah', function (): void {
    deletePageConfirm('123456', ['email' => 'bukan-email'])
        ->assertUnprocessable()
        ->assertSee('Kirim kode')
        ->assertSee('Email harus berupa alamat email yang benar.');
});

it('menolak kode yang salah, dan setelah 5 kali salah kodenya tidak berlaku', function (): void {
    $member = MobileAccount::member();
    deletePageCode()->assertOk();
    $code = MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount);

    foreach (range(1, 4) as $attempt) {
        deletePageConfirm(MobileAccount::wrongCode($code))
            ->assertUnprocessable()
            ->assertSee('aria-invalid="true" aria-describedby="code-error"', false)
            ->assertSee('Kode salah.');
    }

    deletePageConfirm(MobileAccount::wrongCode($code))->assertUnprocessable()->assertSee('Kode sudah tidak berlaku. Minta kode baru.');

    // Lewat batas 5 percobaan per menit, lalu kode yang benar pun tidak berlaku lagi.
    $this->travel(1)->minutes();
    deletePageConfirm($code)->assertUnprocessable()->assertSee('Kode sudah tidak berlaku. Minta kode baru.');
    expect($member->refresh()->trashed())->toBeFalse();
});

it('kode berlaku 30 menit', function (int $seconds, int $status): void {
    $member = MobileAccount::member();
    deletePageCode()->assertOk();
    $code = MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount);

    $this->travel($seconds)->seconds();

    deletePageConfirm($code)->assertStatus($status);
})->with([
    '29 menit 59 detik' => [1799, 200],
    'tepat 30 menit' => [1800, 422],
]);

it('menjawab kode untuk email yang tidak dipakai member seperti kode yang salah', function (): void {
    deletePageCode('tidak-ada@example.test')->assertOk();

    deletePageConfirm('123456', ['email' => 'tidak-ada@example.test'])
        ->assertUnprocessable()
        ->assertSee('Kode salah.');
});

it('tidak menerima kode dari aplikasi untuk tujuan lain', function (): void {
    $member = MobileAccount::member(['email_verified_at' => null]);
    $this->withToken(MobileAccount::token($member))->postJson('/api/mobile/v1/me/email/verification')->assertStatus(202);

    deletePageConfirm(MobileAccount::sentCode($member, AuthCodePurpose::VerifyEmail))
        ->assertUnprocessable()
        ->assertSee('Kode sudah tidak berlaku. Minta kode baru.');
    expect($member->refresh()->trashed())->toBeFalse();
});

it('menolak penghapusan selama masih ada booking aktif, setelah kode terbukti', function (): void {
    $member = MobileAccount::member();
    $room = deletePageRoom();
    $later = bookNights($room, ['2026-12-20'], 1, BookingStatus::Paid, member: $member);
    $sooner = bookNights($room, ['2026-12-05'], 1, BookingStatus::Paid, member: $member);

    // Kode tetap dikirim, supaya langkah email tidak membuka adanya booking.
    deletePageCode()->assertOk();

    deletePageConfirm(MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount))
        ->assertStatus(409)
        ->assertSee('Akun belum bisa dihapus')
        ->assertSee('Akun belum bisa dihapus karena masih ada booking yang menunggu pembayaran atau belum selesai menginap.')
        ->assertSeeInOrder(['Booking yang masih berjalan:', $sooner->code, $later->code])
        ->assertDontSee('<form', false);

    expect($member->refresh()->trashed())->toBeFalse()
        ->and($member->email)->toBe(MobileAccount::EMAIL);
    Notification::assertSentOnDemandTimes(MemberAccountDeleted::class, 0);
});

it('memakai bahasa Inggris bila browser memintanya', function (): void {
    $this->withHeader('Accept-Language', 'en-US,en;q=0.9');
    $app = config('app.name');
    $member = MobileAccount::member();

    $this->get(DELETE_PAGE)
        ->assertOk()
        ->assertSee('<html lang="en">', false)
        ->assertSee('Delete your '.$app.' account')
        ->assertSee('How to delete your account')
        ->assertSee('<a href="/privacy-policy#7-how-long-we-keep-your-data">', false);

    deletePageCode()->assertOk()->assertSee('Enter the code');
    Notification::assertSentTo($member, MemberEmailCode::class, fn (MemberEmailCode $notification): bool => $notification->locale === 'en');

    deletePageConfirm(MobileAccount::sentCode($member, AuthCodePurpose::DeleteAccount))
        ->assertOk()
        ->assertSee('Your account has been deleted')
        ->assertSee('Your account and its profile data have been deleted.');
    Notification::assertSentOnDemand(MemberAccountDeleted::class, fn (MemberAccountDeleted $notification): bool => $notification->locale === 'en');
});
