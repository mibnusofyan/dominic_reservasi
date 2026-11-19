<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Country;
use App\Domain\Member\Member;
use App\Domain\Staff\Staff;
use App\Notifications\MemberAccountCreated;
use App\Notifications\MemberResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua', 'code' => 'DUA']);
    $this->room = roomFor($this->hotel);
    $this->otherRoom = roomFor($this->other, ['name' => 'Kamar Dua']);
    $this->indonesia = Country::query()->create(['iso2' => 'ID', 'iso3' => 'IDN', 'name' => 'Indonesia', 'phone_code' => '62']);
    $this->malaysia = Country::query()->create(['iso2' => 'MY', 'iso3' => 'MYS', 'name' => 'Malaysia', 'phone_code' => '60']);

    Permission::findOrCreate('members.manage', 'staff');
    Role::findOrCreate('staf-member', 'staff')->syncPermissions(['members.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-member');
    $this->staff->hotels()->attach($this->hotel);
});

it('menambahkan member tanpa password, lalu mengirim tautan untuk membuat password di situs hotel aktif', function (): void {
    Notification::fake();

    $response = $this->actingAs($this->staff, 'staff')->post('/admin/members', [
        'first_name' => '  Sari ', 'last_name' => 'Dewi', 'email' => ' Sari.Dewi@Contoh.TEST ',
        'phone' => '0812 3333 4444', 'country_id' => (string) $this->malaysia->id,
        // Isian yang tidak ada di formulir diabaikan: staf tidak bisa menetapkan password atau persetujuan tamu.
        'password' => 'rahasia-staf', 'accepts_marketing' => '1', 'email_verified_at' => '2026-01-01',
    ]);

    $member = Member::query()->where('email', 'sari.dewi@contoh.test')->sole();
    $response->assertRedirect(route('admin.members.show', ['member' => $member->id]))
        ->assertSessionHas('status', 'Member ditambahkan. Email berisi tautan untuk membuat password dikirim ke sari.dewi@contoh.test.');
    expect($member->only(['first_name', 'last_name', 'phone', 'country_id', 'password', 'legacy_password', 'email_verified_at', 'accepts_marketing', 'created_by_hotel_id']))
        ->toBe([
            'first_name' => 'Sari', 'last_name' => 'Dewi', 'phone' => '0812 3333 4444', 'country_id' => $this->malaysia->id,
            'password' => null, 'legacy_password' => null, 'email_verified_at' => null, 'accepts_marketing' => false,
            'created_by_hotel_id' => $this->hotel->id,
        ])
        ->and($member->joined_at?->toDateString())->toBe(today()->toDateString());

    $sent = null;
    Notification::assertSentToTimes($member, MemberAccountCreated::class, 1);
    Notification::assertSentTo($member, MemberAccountCreated::class, function (MemberAccountCreated $notification) use (&$sent): bool {
        $sent = $notification;

        return true;
    });
    // Situs hotel aktif, dengan skema dan port request yang sedang berjalan (Hotel::url()).
    expect($sent->url)->toMatch('#^http://satu\.dominicgroups\.test(:\d+)?/reset-password/[0-9a-f]{64}\?email=sari\.dewi%40contoh\.test$#')
        ->and($sent->hotelName)->toBe('Hotel Satu')
        ->and($sent->memberName)->toBe('Sari Dewi')
        ->and($sent->locale)->toBe('id');

    $mail = $sent->toMail($member);
    expect($mail->subject)->toBe('Akun Anda di Hotel Satu sudah dibuat')
        ->and($mail->greeting)->toBe('Halo Sari Dewi,')
        ->and($mail->actionText)->toBe('Buat password')
        ->and($mail->actionUrl)->toBe($sent->url)
        ->and($mail->introLines)->toBe(['Staf Hotel Satu membuat akun member untuk email ini. Dengan akun ini Anda bisa memesan kamar dan melihat riwayat pemesanan di semua hotel kami. Buat password Anda lewat tombol di bawah.'])
        ->and($mail->outroLines)->toBe([
            'Tautan ini berlaku selama 60 menit dan hanya bisa dipakai satu kali.',
            'Bila tautannya sudah tidak berlaku, buka halaman masuk di situs kami, pilih "Lupa password?", lalu masukkan email ini.',
            'Bila Anda tidak merasa meminta akun ini, abaikan email ini.',
        ]);

    $entry = Activity::query()->inLog('members')->sole();
    expect($entry->event)->toBe('created')
        ->and($entry->description)->toBe('Member ditambahkan; tautan untuk membuat password dikirim')
        ->and($entry->subject_id)->toBe($member->id)
        ->and($entry->causer_id)->toBe($this->staff->id)
        ->and($entry->getProperty('hotel_id'))->toBe($this->hotel->id);

    // Member baru langsung terlihat oleh hotel ini, walau belum pernah booking.
    $this->actingAs($this->staff, 'staff')->get('/admin/members')->assertSee('Sari Dewi')->assertSee('Belum bisa masuk');
    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$member->id)
        ->assertSee('Malaysia')
        ->assertSee('(ditambahkan staf Hotel Satu)')
        ->assertSee('Belum bisa masuk: belum punya password')
        ->assertSee('Member ditambahkan; tautan untuk membuat password dikirim');

    // Tautannya berfungsi di situs hotel: member membuat passwordnya sendiri, dan emailnya ikut terverifikasi.
    $this->get($sent->url)->assertOk();
    $this->post('http://satu.dominicgroups.test/reset-password', [
        'token' => Str::between($sent->url, '/reset-password/', '?'),
        'email' => 'sari.dewi@contoh.test',
        'password' => 'rahasia-baru',
        'password_confirmation' => 'rahasia-baru',
    ])->assertSessionHasNoErrors()->assertRedirectContains('/login');

    $member->refresh();
    expect(Hash::check('rahasia-baru', (string) $member->password))->toBeTrue()
        ->and($member->email_verified_at)->not->toBeNull();
});

it('menolak isian member yang tidak sah', function (array $overrides, string $field, string $message): void {
    Notification::fake();
    $data = $overrides + ['first_name' => 'Sari', 'last_name' => 'Dewi', 'email' => 'sari@contoh.test', 'phone' => '0812 3333 4444', 'country_id' => $this->indonesia->id];

    $this->actingAs($this->staff, 'staff')->post('/admin/members', $data)->assertSessionHasErrors([$field => $message]);

    expect(Member::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'nama depan kosong' => [['first_name' => '   '], 'first_name', 'Nama depan wajib diisi.'],
    'nama depan terlalu panjang' => [['first_name' => str_repeat('a', 51)], 'first_name', 'Nama depan paling banyak 50 karakter.'],
    'nama belakang terlalu panjang' => [['last_name' => str_repeat('a', 101)], 'last_name', 'Nama belakang paling banyak 100 karakter.'],
    'email kosong' => [['email' => ''], 'email', 'Email wajib diisi.'],
    'email tidak sah' => [['email' => 'bukan-email'], 'email', 'Email harus berupa alamat email yang benar.'],
    'email terlalu panjang' => [['email' => 'tamu@'.implode('.', array_fill(0, 10, str_repeat('b', 14))).'.test'], 'email', 'Email paling banyak 150 karakter.'],
    'telepon tidak sah' => [['phone' => 'telepon saya'], 'phone', 'Format nomor telepon tidak benar.'],
    'telepon terlalu panjang' => [['phone' => '0812 3456 7890 1234 5'], 'phone', 'Nomor telepon paling banyak 20 karakter.'],
    'negara kosong' => [['country_id' => ''], 'country_id', 'Negara wajib diisi.'],
    'negara tidak ada' => [['country_id' => '999999'], 'country_id', 'Negara yang dipilih tidak tersedia.'],
]);

it('menolak email yang sudah dipakai member lain, termasuk akun yang sudah dihapus', function (): void {
    Notification::fake();
    Member::factory()->create(['email' => 'ada@contoh.test']);
    Member::factory()->create(['email' => 'hapus@contoh.test'])->delete();
    $data = ['first_name' => 'Sari', 'country_id' => $this->indonesia->id];

    foreach ([' ADA@Contoh.test ', 'hapus@contoh.test'] as $email) {
        $this->actingAs($this->staff, 'staff')->post('/admin/members', $data + ['email' => $email])
            ->assertSessionHasErrors(['email' => 'Email ini sudah terdaftar sebagai member.']);
    }

    expect(Member::withTrashed()->count())->toBe(2);
    Notification::assertNothingSent();
});

it('menampilkan galat formulir tambah member di isiannya dan menyimpan isian yang diketik', function (): void {
    $this->actingAs($this->staff, 'staff')->get('/admin/members/create')
        ->assertOk()
        ->assertSee('<title>Tambah member — Panel Admin</title>', false)
        ->assertSee('situs Hotel Satu')
        ->assertSee('<option value="'.$this->indonesia->id.'" selected>Indonesia</option>', false)
        ->assertSee('<option value="'.$this->malaysia->id.'" >Malaysia</option>', false)
        ->assertDontSee('aria-invalid', false);

    $this->actingAs($this->staff, 'staff')->from('/admin/members/create')->post('/admin/members', [
        'first_name' => '', 'last_name' => 'Dewi', 'email' => ' Bukan Email ', 'phone' => 'telepon saya', 'country_id' => $this->malaysia->id,
    ])->assertRedirect('/admin/members/create');

    $this->actingAs($this->staff, 'staff')->get('/admin/members/create')
        ->assertSee('aria-invalid="true" aria-describedby="first_name-error"', false)
        ->assertSee('<p id="first_name-error" class="mt-1 text-sm text-red-700">Nama depan wajib diisi.</p>', false)
        ->assertSee('aria-describedby="email-hint email-error"', false)
        ->assertSee('id="email-error"', false)
        ->assertSee('aria-describedby="phone-hint phone-error"', false)
        ->assertSee('Format nomor telepon tidak benar.')
        ->assertSee('aria-describedby="last_name-hint"', false)
        ->assertSee('value="Dewi"', false)
        ->assertSee('value="bukan email"', false)
        ->assertSee('Email harus berupa alamat email yang benar.')
        ->assertSee('value="telepon saya"', false)
        ->assertSee('<option value="'.$this->malaysia->id.'" selected>Malaysia</option>', false);
});

it('mengirim tautan atur password ke situs hotel aktif, dalam bahasa booking terakhir member', function (): void {
    Notification::fake();
    $member = Member::factory()->create(['email' => 'lama@contoh.test']);
    bookNights($this->room, [today()->addDays(5)->toDateString()], 1, BookingStatus::Paid, member: $member)->forceFill(['locale' => 'id'])->save();
    bookNights($this->otherRoom, [today()->addDays(6)->toDateString()], 1, BookingStatus::Paid, member: $member)->forceFill(['locale' => 'en'])->save();
    bookNights($this->room, [today()->addDays(7)->toDateString()], 1, BookingStatus::Expired, member: $member);
    $send = fn () => $this->actingAs($this->staff, 'staff')->post('/admin/members/'.$member->id.'/password-link')
        ->assertRedirect(route('admin.members.show', ['member' => $member->id]));
    $logged = fn (): int => Activity::query()->inLog('members')->where('event', 'password_link_sent')
        ->where('subject_id', $member->id)->where('causer_id', $this->staff->id)->where('properties->hotel_id', $this->hotel->id)->count();

    $send()->assertSessionHas('status', 'Tautan untuk mengatur password dikirim ke lama@contoh.test.');

    Notification::assertSentTo($member, MemberResetPassword::class, fn (MemberResetPassword $notification): bool => preg_match('#^http://satu\.dominicgroups\.test(:\d+)?/reset-password/[0-9a-f]{64}\?email=lama%40contoh\.test$#', $notification->url) === 1
        && $notification->locale === 'en');
    Notification::assertNotSentTo($member, MemberAccountCreated::class);
    expect($logged())->toBe(1)
        ->and(DB::table('member_password_reset_tokens')->where('email', 'lama@contoh.test')->count())->toBe(1);

    // Dikirim lagi sebelum satu menit: ditahan, sama dengan halaman lupa password.
    $send()->assertSessionHas('warning', 'Tautan untuk member ini baru saja dikirim. Tunggu satu menit sebelum mengirim lagi.');
    Notification::assertSentToTimes($member, MemberResetPassword::class, 1);
    expect($logged())->toBe(1);

    $this->travel(61)->seconds();
    $send()->assertSessionHas('status', 'Tautan untuk mengatur password dikirim ke lama@contoh.test.');
    Notification::assertSentToTimes($member, MemberResetPassword::class, 2);
    expect($logged())->toBe(2);

    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$member->id)
        ->assertSee('Tautan untuk mengatur password dikirim');
});

it('memakai alamat aplikasi bila hotel belum punya domain, dan bahasa Indonesia bila bahasa member tidak diketahui', function (): void {
    Notification::fake();
    config(['app.url' => 'https://reservasi.dominic.test']);
    $this->staff->hotels()->sync([$this->other->id]);
    $member = guestMember($this->otherRoom, ['email' => 'tanpa.domain@contoh.test']);

    $this->actingAs($this->staff, 'staff')->post('/admin/members/'.$member->id.'/password-link')
        ->assertSessionHas('status', 'Tautan untuk mengatur password dikirim ke tanpa.domain@contoh.test.');

    Notification::assertSentTo($member, MemberResetPassword::class, fn (MemberResetPassword $notification): bool => str_starts_with($notification->url, 'https://reservasi.dominic.test/reset-password/')
        && $notification->locale === 'id');
});

it('mengirim tautan dari akun super admin yang bisa membuka beberapa hotel', function (): void {
    Notification::fake();
    $admin = Staff::factory()->superAdmin()->create();
    $member = guestMember($this->room, ['email' => 'super@contoh.test']);

    // Hotel aktif super admin dimuat bersama hotel lain, jadi domainnya harus dimuat sebelum alamat situsnya dibuat.
    $this->actingAs($admin, 'staff')->post('/admin/members/'.$member->id.'/password-link')
        ->assertSessionHas('status', 'Tautan untuk mengatur password dikirim ke super@contoh.test.');

    Notification::assertSentTo($member, MemberResetPassword::class, fn (MemberResetPassword $notification): bool => preg_match('#^http://satu\.dominicgroups\.test(:\d+)?/reset-password/#', $notification->url) === 1);
});

it('tidak mengirim tautan bagi member tanpa email', function (): void {
    Notification::fake();
    $member = guestMember($this->room, ['first_name' => 'Tanpa', 'last_name' => 'Surel', 'email' => null, 'password' => null]);

    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$member->id)
        ->assertOk()
        ->assertSee('Member ini tidak punya email, jadi tautan tidak bisa dikirim.')
        ->assertDontSee('Kirim tautan atur password');
    $this->actingAs($this->staff, 'staff')->post('/admin/members/'.$member->id.'/password-link')
        ->assertRedirect(route('admin.members.show', ['member' => $member->id]))
        ->assertSessionHas('error', 'Member ini tidak punya email, jadi tautan tidak bisa dikirim.');

    Notification::assertNothingSent();
    expect(Activity::query()->inLog('members')->count())->toBe(0)
        ->and(DB::table('member_password_reset_tokens')->count())->toBe(0);
});
