<?php

declare(strict_types=1);

use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Country;
use App\Domain\Member\Member;
use App\Domain\Member\MemberEvent;
use App\Domain\Member\MemberHistory;
use App\Domain\Member\MemberSocialAccount;
use App\Domain\Staff\Staff;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua', 'code' => 'DUA']);
    $this->room = roomFor($this->hotel);
    $this->otherRoom = roomFor($this->other, ['name' => 'Kamar Dua']);

    // Seperti role hasil impor: hak per modul, dan staf hanya ditugaskan ke hotelnya.
    Permission::findOrCreate('members.manage', 'staff');
    Role::findOrCreate('staf-member', 'staff')->syncPermissions(['members.manage']);
    $this->staff = Staff::factory()->create();
    $this->staff->assignRole('staf-member');
    $this->staff->hotels()->attach($this->hotel);
});

it('menampilkan tamu hotel aktif dan member yang ditambahkan hotel ini, tanpa member lain', function (): void {
    $paid = guestMember($this->room, ['first_name' => 'Ani', 'last_name' => 'Lunas']);
    guestMember($this->room, ['first_name' => 'Budi', 'last_name' => 'Kedaluwarsa'], BookingStatus::Expired);
    $both = guestMember($this->room, ['first_name' => 'Citra', 'last_name' => 'Dua Hotel']);
    bookNights($this->room, [today()->addDays(20)->toDateString()], 1, BookingStatus::Cancelled, member: $both);
    bookNights($this->otherRoom, [today()->addDays(20)->toDateString()], 1, BookingStatus::Paid, member: $both);
    Member::factory()->create(['first_name' => 'Dedi', 'last_name' => 'Ditambahkan', 'created_by_hotel_id' => $this->hotel->id]);
    guestMember($this->otherRoom, ['first_name' => 'Eka', 'last_name' => 'Hotel Lain']);
    Member::factory()->create(['first_name' => 'Fajar', 'last_name' => 'Tanpa Booking']);
    Member::factory()->create(['first_name' => 'Gita', 'last_name' => 'Ditambahkan Hotel Lain', 'created_by_hotel_id' => $this->other->id]);

    $this->actingAs($this->staff, 'staff')->get('/admin/members')
        ->assertOk()
        ->assertSee('<title>Member — Panel Admin</title>', false)
        ->assertSee('Tamu yang pernah booking di Hotel Satu')
        ->assertSee('4 member')
        // Terbaru lebih dulu, dengan jumlah booking di hotel ini saja, apa pun statusnya.
        ->assertSeeInOrder(['Dedi Ditambahkan', 'text-right">0</td>', 'Citra Dua Hotel', 'text-right">2</td>',
            'Budi Kedaluwarsa', 'text-right">1</td>', 'Ani Lunas', 'text-right">1</td>'], false)
        ->assertSee('href="'.route('admin.members.show', ['member' => $paid->id]).'"', false)
        ->assertSee('href="'.route('admin.members.create').'"', false)
        ->assertDontSee('Eka Hotel Lain')
        ->assertDontSee('Fajar Tanpa Booking')
        ->assertDontSee('Gita Ditambahkan Hotel Lain')
        ->assertDontSee('Semua member')
        ->assertDontSee('Hapus filter');
});

it('menandai cara masuk dan email yang belum terverifikasi, tanpa menampilkan hash password', function (): void {
    $withPassword = guestMember($this->room, ['first_name' => 'Pakai', 'last_name' => 'Password']);
    guestMember($this->room, ['first_name' => 'Pakai', 'last_name' => 'MD5', 'password' => null, 'legacy_password' => md5('rahasia-lama')]);
    $google = guestMember($this->room, ['first_name' => 'Pakai', 'last_name' => 'Google', 'password' => null]);
    MemberSocialAccount::query()->create(['member_id' => $google->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
    $both = guestMember($this->room, ['first_name' => 'Pakai', 'last_name' => 'Keduanya']);
    MemberSocialAccount::query()->create(['member_id' => $both->id, 'provider' => 'google', 'provider_user_id' => 'g-2']);
    guestMember($this->room, ['first_name' => 'Belum', 'last_name' => 'Bisa', 'password' => null, 'email_verified_at' => null]);
    guestMember($this->room, ['first_name' => 'Tanpa', 'last_name' => 'Surel', 'email' => null, 'password' => null, 'email_verified_at' => null]);

    $html = $this->actingAs($this->staff, 'staff')->get('/admin/members')
        ->assertOk()
        ->assertDontSee(md5('rahasia-lama'))
        ->assertDontSee((string) $withPassword->password)
        ->assertDontSee('$2y$', false)
        ->getContent();

    // Baris tampil terbaru lebih dulu; setiap potongan adalah satu baris tabel.
    $row = fn (string $from, ?string $to): string => $to === null ? Str::after($html, $from) : Str::between($html, $from, $to);

    expect($row('Tanpa Surel', 'Belum Bisa'))->toContain('Tanpa email')->toContain('Belum bisa masuk')->not->toContain('belum terverifikasi')
        ->and($row('Belum Bisa', 'Pakai Keduanya'))->toContain('Email belum terverifikasi')->toContain('Belum bisa masuk')->not->toContain('>Password<')
        ->and($row('Pakai Keduanya', 'Pakai Google'))->toContain('>Password<')->toContain('>Google<')->not->toContain('Belum bisa masuk')
        ->and($row('Pakai Google', 'Pakai MD5'))->toContain('>Google<')->not->toContain('>Password<')->not->toContain('Belum bisa masuk')
        ->and($row('Pakai MD5', 'Pakai Password'))->toContain('>Password<')->not->toContain('>Google<')
        ->and($row('Pakai Password', null))->toContain('>Password<')->not->toContain('>Google<')->not->toContain('terverifikasi');
});

it('mencari member menurut nama lengkap, email, dan telepon dengan awalan 0 maupun 62', function (): void {
    guestMember($this->room, ['first_name' => 'Budi', 'last_name' => 'Santoso', 'email' => 'budi@contoh.test', 'phone' => '0812-3456-7890']);
    guestMember($this->room, ['first_name' => 'Citra', 'last_name' => 'Lestari', 'email' => 'citra@contoh.test', 'phone' => '+62 813 1111 2222']);
    guestMember($this->room, ['first_name' => 'Dewi', 'last_name' => 'Kurung', 'email' => 'dewi@contoh.test', 'phone' => '(0281) 657488']);
    guestMember($this->otherRoom, ['first_name' => 'Budi', 'last_name' => 'Hotel Lain', 'email' => 'budi.lain@contoh.test']);

    $search = fn (string $keyword) => $this->actingAs($this->staff, 'staff')->get('/admin/members?q='.urlencode($keyword))->assertOk();

    $search('budi santoso')->assertSee('1 member cocok dengan pencarian')->assertSee('Budi Santoso')
        ->assertDontSee('Citra Lestari')->assertDontSee('Budi Hotel Lain')->assertSee('Hapus filter')
        ->assertSee('value="budi santoso"', false);
    $search('CITRA@contoh')->assertSee('Citra Lestari')->assertDontSee('Budi Santoso');
    $search('0812-3456')->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');
    $search('6281234567890')->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');
    $search('0813 1111 2222')->assertSee('Citra Lestari')->assertDontSee('Budi Santoso');
    $search('0281657488')->assertSee('Dewi Kurung')->assertDontSee('Budi Santoso');
    // Potongan nomor di bawah enam angka dicari apa adanya, tanpa membuang tanda baca, supaya tidak muncul kecocokan
    // kebetulan: "23" tidak cocok dengan 0812-3456-7890.
    $search('7890')->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');
    $search('23')->assertSee('0 member cocok dengan pencarian');
    // Kata kunci yang mencampur huruf dan angka tidak dicocokkan sebagai nomor telepon.
    $search('Budi 0812345678')->assertSee('0 member cocok dengan pencarian');
    $search('Budi')->assertSee('1 member')->assertDontSee('Budi Hotel Lain');
    $search('%')->assertSee('0 member cocok dengan pencarian')->assertSee('Tidak ada member yang cocok dengan pencarian ini.');
});

it('membagi daftar member per 25', function (): void {
    foreach (range(1, 26) as $number) {
        guestMember($this->room, ['first_name' => 'Tamu', 'last_name' => sprintf('Nomor%02d', $number)]);
    }

    $this->actingAs($this->staff, 'staff')->get('/admin/members')
        ->assertSee('26 member')
        ->assertSeeInOrder(['Tamu Nomor26', 'Tamu Nomor02'])
        ->assertDontSee('Tamu Nomor01')
        ->assertSee('page=2', false);
    $this->actingAs($this->staff, 'staff')->get('/admin/members?page=2')
        ->assertSee('Tamu Nomor01')
        ->assertDontSee('Tamu Nomor02');
});

it('hanya super admin yang bisa melihat semua member', function (): void {
    guestMember($this->room, ['first_name' => 'Tamu', 'last_name' => 'Hotel Ini']);
    guestMember($this->otherRoom, ['first_name' => 'Tamu', 'last_name' => 'Hotel Lain']);
    Member::factory()->create(['first_name' => 'Belum', 'last_name' => 'Booking']);
    $admin = Staff::factory()->superAdmin()->create();

    // Bawaannya tamu hotel aktif, dengan pilihan untuk melihat semua member.
    $this->actingAs($admin, 'staff')->get('/admin/members')
        ->assertSee('1 member')->assertSee('Tamu Hotel Ini')->assertDontSee('Tamu Hotel Lain')
        ->assertSee('<option value="all" >Semua member</option>', false)
        ->assertDontSee('Hapus filter');
    $this->actingAs($admin, 'staff')->get('/admin/members?scope=all')
        ->assertSee('3 member')
        ->assertSeeInOrder(['Belum Booking', 'Tamu Hotel Lain', 'Tamu Hotel Ini'])
        ->assertSee('<option value="all" selected>Semua member</option>', false)
        ->assertSee('Semua member dari semua hotel. Hanya super admin yang bisa melihat daftar ini.')
        ->assertSee('Hapus filter');
    $this->actingAs($admin, 'staff')->get('/admin/members?scope=all&q=Lain')
        ->assertSee('1 member cocok dengan pencarian')->assertSee('Tamu Hotel Lain')->assertDontSee('Tamu Hotel Ini');

    // Staf hotel tidak punya pilihan itu, dan alamat yang disunting tangan diabaikan.
    $this->actingAs($this->staff, 'staff')->get('/admin/members?scope=all')
        ->assertSee('1 member')->assertSee('Tamu Hotel Ini')
        ->assertDontSee('Tamu Hotel Lain')->assertDontSee('Belum Booking')
        ->assertDontSee('Semua member')->assertDontSee('Hapus filter');
});

it('menampilkan rincian member dan booking-nya di hotel aktif saja', function (): void {
    $indonesia = Country::query()->create(['iso2' => 'ID', 'iso3' => 'IDN', 'name' => 'Indonesia', 'phone_code' => '62']);
    $member = Member::factory()->create([
        'first_name' => 'Rina', 'last_name' => 'Wati', 'email' => 'rina@contoh.test', 'phone' => '0812 0000 1111',
        'country_id' => $indonesia->id, 'accepts_marketing' => true, 'joined_at' => '2025-03-04',
        'password' => null, 'legacy_password' => md5('lama'),
    ]);
    $first = bookNights($this->room, [today()->addDays(10)->toDateString()], 1, BookingStatus::Paid, member: $member);
    $first->forceFill(['total' => 300_000])->save();
    $second = bookNights($this->room, [today()->addDays(20)->toDateString()], 1, BookingStatus::Expired, member: $member);
    $foreign = bookNights($this->otherRoom, [today()->addDays(30)->toDateString()], 1, BookingStatus::Paid, member: $member);

    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$member->id)
        ->assertOk()
        ->assertSee('<title>Member Rina Wati — Panel Admin</title>', false)
        ->assertSeeInOrder(['Rina Wati', 'rina@contoh.test', 'Terverifikasi', '0812 0000 1111', 'Indonesia', 'Password',
            'Bersedia menerima', '4 Maret 2025'])
        ->assertDontSee('ditambahkan staf')
        ->assertSee('Booking di Hotel Satu')
        ->assertSee('2 booking')
        ->assertSeeInOrder([$second->code, 'Kedaluwarsa', $first->code, 'Lunas', 'Rp300.000'])
        ->assertDontSee($foreign->code)
        ->assertDontSee('di hotel lain')
        // Staf ini tidak punya hak booking, jadi kodenya bukan tautan.
        ->assertDontSee('href="'.route('admin.bookings.show', ['code' => $first->code]).'"', false)
        ->assertDontSee(md5('lama'))
        ->assertDontSee('$2y$', false)
        ->assertSee('Kirim tautan atur password')
        ->assertSee('berlaku 60 menit')
        ->assertSee('Belum ada tindakan staf pada akun ini.');

    // Super admin juga melihat jumlah booking di hotel lain, dan kode booking menjadi tautan karena ia punya semua hak.
    $admin = Staff::factory()->superAdmin()->create();
    $this->actingAs($admin, 'staff')->get('/admin/members/'.$member->id)
        ->assertOk()
        ->assertSee('Member ini juga punya 1 booking di hotel lain.')
        ->assertSee('href="'.route('admin.bookings.show', ['code' => $first->code]).'"', false)
        ->assertDontSee($foreign->code);

    // Member tanpa booking di hotel ini, yang ditambahkan stafnya, juga punya halaman.
    $added = Member::factory()->create(['created_by_hotel_id' => $this->hotel->id, 'accepts_marketing' => false, 'email_verified_at' => null]);
    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$added->id)
        ->assertOk()
        ->assertSee('(ditambahkan staf Hotel Satu)')
        ->assertSee('Belum terverifikasi')
        ->assertSeeInOrder(['Email promosi', 'Tidak'])
        ->assertSee('Belum ada booking di hotel ini.');

    // Cara masuk: Google saja, atau password dan Google.
    $google = guestMember($this->room, ['password' => null]);
    MemberSocialAccount::query()->create(['member_id' => $google->id, 'provider' => 'google', 'provider_user_id' => 'g-3']);
    $bothWays = guestMember($this->room);
    MemberSocialAccount::query()->create(['member_id' => $bothWays->id, 'provider' => 'google', 'provider_user_id' => 'g-4']);
    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$google->id)
        ->assertSeeInOrder(['Cara masuk', 'Google', 'Email promosi'])
        ->assertDontSee('Password dan Google');
    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$bothWays->id)
        ->assertSeeInOrder(['Cara masuk', 'Password dan Google', 'Email promosi']);
});

it('membagi booking member per 10 di halamannya', function (): void {
    $member = Member::factory()->create();
    $codes = [];
    foreach (range(1, 11) as $day) {
        $codes[] = bookNights($this->room, [today()->addDays($day)->toDateString()], 1, BookingStatus::Paid, member: $member)->code;
    }

    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$member->id)
        ->assertSee('11 booking')
        ->assertSee($codes[10])
        ->assertSee($codes[1])
        ->assertDontSee($codes[0])
        ->assertSee('page=2#booking', false);
    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$member->id.'?page=2')
        ->assertSee($codes[0])
        ->assertDontSee($codes[1]);
});

it('menjawab 404 untuk member di luar hotel aktif, kecuali bagi super admin', function (): void {
    Notification::fake();
    $foreign = guestMember($this->otherRoom, ['first_name' => 'Tamu', 'last_name' => 'Hotel Lain']);
    $nobody = Member::factory()->create();
    $addedElsewhere = Member::factory()->create(['created_by_hotel_id' => $this->other->id]);
    $deleted = guestMember($this->room);
    $deleted->delete();

    foreach ([$foreign, $nobody, $addedElsewhere, $deleted] as $member) {
        $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$member->id)->assertNotFound();
        $this->actingAs($this->staff, 'staff')->post('/admin/members/'.$member->id.'/password-link')->assertNotFound();
    }

    $admin = Staff::factory()->superAdmin()->create();
    $this->actingAs($admin, 'staff')->get('/admin/members/'.$foreign->id)->assertOk()->assertSee('Tamu Hotel Lain');
    $this->actingAs($admin, 'staff')->get('/admin/members/'.$nobody->id)->assertOk()->assertDontSee('di hotel lain');
    $this->actingAs($admin, 'staff')->get('/admin/members/'.$deleted->id)->assertNotFound();

    Notification::assertNothingSent();
});

it('meminta hak member untuk halaman member dan menunya', function (): void {
    $member = guestMember($this->room);
    $menu = 'href="'.route('admin.members.index').'"';
    $withoutPermission = Staff::factory()->create();
    $withoutPermission->hotels()->attach($this->hotel);

    $this->actingAs($withoutPermission, 'staff')->get('/admin/members')->assertForbidden();
    $this->actingAs($withoutPermission, 'staff')->get('/admin/members/create')->assertForbidden();
    $this->actingAs($withoutPermission, 'staff')->post('/admin/members', ['first_name' => 'Tamu', 'email' => 'tamu@contoh.test'])->assertForbidden();
    $this->actingAs($withoutPermission, 'staff')->get('/admin/members/'.$member->id)->assertForbidden();
    $this->actingAs($withoutPermission, 'staff')->post('/admin/members/'.$member->id.'/password-link')->assertForbidden();
    $this->actingAs($withoutPermission, 'staff')->get('/admin')->assertOk()->assertDontSee($menu, false);
    $this->actingAs($this->staff, 'staff')->get('/admin')->assertOk()->assertSee($menu, false);

    // Staf yang belum ditugaskan ke hotel mana pun tidak punya hotel aktif.
    $unassigned = Staff::factory()->create();
    $unassigned->assignRole('staf-member');
    $this->actingAs($unassigned, 'staff')->get('/admin/members')->assertForbidden();
    $this->actingAs($unassigned, 'staff')->get('/admin/members/create')->assertForbidden();
    expect(Member::query()->where('email', 'tamu@contoh.test')->exists())->toBeFalse();
});

it('menautkan akun member di rincian booking bagi staf yang punya hak member', function (): void {
    Permission::findOrCreate('bookings.manage', 'staff');
    $member = Member::factory()->create(['first_name' => 'Tautan', 'last_name' => 'Member']);
    $booking = bookNights($this->room, [today()->addDays(10)->toDateString()], 1, BookingStatus::Paid, member: $member);
    $link = 'href="'.route('admin.members.show', ['member' => $member->id]).'"';

    $both = Staff::factory()->create();
    $both->givePermissionTo(['bookings.manage', 'members.manage']);
    $both->hotels()->attach($this->hotel);
    $bookingsOnly = Staff::factory()->create();
    $bookingsOnly->givePermissionTo('bookings.manage');
    $bookingsOnly->hotels()->attach($this->hotel);

    $this->actingAs($both, 'staff')->get('/admin/bookings/'.$booking->code)->assertOk()->assertSee($link, false)->assertSee('Tautan Member');
    $this->actingAs($bookingsOnly, 'staff')->get('/admin/bookings/'.$booking->code)->assertOk()->assertDontSee($link, false)->assertSee('Tautan Member');

    $member->delete();
    $this->actingAs($both, 'staff')->get('/admin/bookings/'.$booking->code)
        ->assertOk()->assertDontSee($link, false)->assertSee('Tautan Member')->assertSee('(akun sudah dihapus)');
});

it('menampilkan jejak tindakan staf dari hotel aktif, dan dari semua hotel bagi super admin', function (): void {
    $member = guestMember($this->room, ['first_name' => 'Tamu', 'last_name' => 'Berjejak']);
    bookNights($this->otherRoom, [today()->addDays(20)->toDateString()], 1, BookingStatus::Paid, member: $member);
    $colleague = Staff::factory()->create(['first_name' => 'Rekan', 'last_name' => 'Satu']);
    $outsider = Staff::factory()->create(['first_name' => 'Petugas', 'last_name' => 'Dua']);
    $history = app(MemberHistory::class);
    $history->record($member, MemberEvent::PasswordLinkSent, $colleague, $this->hotel);
    $this->travel(1)->minutes();
    $history->record($member, MemberEvent::PasswordLinkSent, $outsider, $this->other);

    $this->actingAs($this->staff, 'staff')->get('/admin/members/'.$member->id)
        ->assertSee('Tautan untuk mengatur password dikirim')
        ->assertSee('Rekan Satu, Hotel Satu')
        ->assertDontSee('Petugas Dua')
        ->assertDontSee('Hotel Dua');

    $admin = Staff::factory()->superAdmin()->create();
    $this->actingAs($admin, 'staff')->get('/admin/members/'.$member->id)
        ->assertSeeInOrder(['Riwayat akun', 'Petugas Dua, Hotel Dua', 'Rekan Satu, Hotel Satu']);
});
