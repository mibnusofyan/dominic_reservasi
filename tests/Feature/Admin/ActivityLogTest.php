<?php

declare(strict_types=1);

use App\Domain\Booking\BookingEvent;
use App\Domain\Booking\BookingHistory;
use App\Domain\Booking\BookingStatus;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelEvent;
use App\Domain\Hotel\HotelHistory;
use App\Domain\Inventory\NightlyRates;
use App\Domain\Inventory\RateSheets;
use App\Domain\Member\Member;
use App\Domain\Member\MemberEvent;
use App\Domain\Member\MemberHistory;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentSettingsHistory;
use App\Domain\Promotion\LoyaltyTier;
use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use App\Domain\Staff\StaffEvent;
use App\Domain\Staff\StaffHistory;
use App\Http\Admin\ActivityEntry;
use App\Http\Admin\Controllers\LoyaltyTierController;
use App\Http\Admin\Controllers\PositionController;
use App\Http\Admin\Controllers\PromoCodeController;
use App\Http\Admin\Controllers\ReviewController;
use App\Http\Admin\Controllers\RoomController;
use App\Support\ChangeLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua']);
    $this->admin = Staff::factory()->superAdmin()->create(['first_name' => 'Ayu', 'last_name' => 'Admin']);
    $this->staff = Staff::factory()->create(['first_name' => 'Rina', 'last_name' => 'Resepsionis']);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Garden']);
});

function newestActivity(): Activity
{
    return Activity::query()->latest('id')->firstOrFail();
}

/**
 * @return list<CarbonImmutable>
 */
function nightsOf(string ...$dates): array
{
    return array_map(CarbonImmutable::parse(...), array_values($dates));
}

function activityRowHtml(string $html, Activity $entry): string
{
    return Str::before(Str::after($html, 'id="catatan-'.$entry->id.'"'), '</tr>');
}

/**
 * Teks satu baris log aktivitas: waktu, pelaku, bagian, hotel, dan perubahannya, dengan spasi dirapikan.
 */
function activityRow(string $html, Activity $entry): string
{
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags('<tr'.activityRowHtml($html, $entry)), ENT_QUOTES)));
}

/**
 * ID catatan menurut urutan tampilnya.
 *
 * @return list<int>
 */
function activityIds(string $html): array
{
    preg_match_all('/id="catatan-(\d+)"/', $html, $matches);

    return array_map(intval(...), $matches[1]);
}

/**
 * @param  list<Activity>  $entries
 * @return list<int>
 */
function idsOf(array $entries): array
{
    return array_map(fn (Activity $entry): int => (int) $entry->id, $entries);
}

it('hanya terbuka untuk super admin, lewat menu setelah Posisi', function (): void {
    // Staf hotel dengan semua hak modul tetap tidak boleh membuka log seluruh grup.
    Permissions::ensure(array_keys(Permissions::MODULES));
    $this->staff->givePermissionTo(array_keys(Permissions::MODULES));
    $this->staff->hotels()->attach($this->hotel);

    $this->actingAs($this->staff, 'staff')->get('/admin/activity-log')->assertForbidden();
    $this->actingAs($this->staff, 'staff')->get('/admin')->assertOk()->assertDontSee('Log aktivitas');

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/activity-log')->assertOk()->getContent();
    $menu = Str::before(Str::after($html, 'aria-label="Menu admin"'), '</nav>');
    preg_match_all('/<a [^>]*>\s*([^<]+?)\s*<\/a>/', $menu, $labels);

    expect(array_slice($labels[1], -2))->toBe(['Posisi', 'Log aktivitas'])
        ->and($menu)->toContain('aria-current="page"')
        ->and($html)->toContain('0 catatan')->toContain('Belum ada perubahan yang tercatat.');
});

it('menampilkan catatan booking serta harga dan jatah beserta pelaku, hotel, dan rinciannya', function (): void {
    $member = Member::factory()->create(['first_name' => 'Siti', 'last_name' => 'Aminah']);
    $booking = bookNights($this->room, ['2026-12-20'], 1, BookingStatus::Pending, member: $member);
    $history = app(BookingHistory::class);
    $history->record($booking, BookingEvent::Created, $member, ['invoice_number' => 'INV-1', 'amount' => 650_000]);
    $created = newestActivity();
    $this->travel(5)->minutes();
    $history->record($booking, BookingEvent::Paid, properties: ['invoice_number' => 'INV-1', 'amount' => 650_000, 'method' => 'VIRTUAL_ACCOUNT_BCA']);
    $paid = newestActivity();
    $history->record($booking, BookingEvent::Cancelled, $this->staff, ['reason' => 'Tamu batal.', 'from' => 'paid', 'guest_notified' => false]);
    $cancelled = newestActivity();
    $rates = app(NightlyRates::class);
    $sheets = app(RateSheets::class);
    $rates->apply($sheets->room($this->room), nightsOf('2026-12-21', '2026-12-22'), 400_000, 4, $this->staff, ['range' => ['from' => '2026-12-21', 'to' => '2026-12-22']]);
    $roomRates = newestActivity();
    $rates->apply($sheets->extrabeds($this->other), nightsOf('2026-12-23'), 100_000, 2, $this->staff);
    $extrabeds = newestActivity();

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/activity-log')->assertOk()->getContent();
    $code = $booking->code;

    expect(activityIds($html))->toBe(idsOf([$extrabeds, $roomRates, $cancelled, $paid, $created]))
        ->and($html)->toContain('5 catatan')
        ->and(activityRow($html, $created))->toBe('10 Des 2026 09:00 Tamu: Siti Aminah Booking Hotel Satu Booking dibuat, menunggu pembayaran: '.$code.' Tagihan INV-1 · Rp650.000')
        ->and(activityRow($html, $paid))->toBe('10 Des 2026 09:05 Sistem Booking Hotel Satu Pembayaran diterima: '.$code.' Tagihan INV-1 · Rp650.000 · Virtual Account BCA')
        ->and(activityRow($html, $cancelled))->toBe('10 Des 2026 09:05 Staf: Rina Resepsionis Booking Hotel Satu Dibatalkan staf hotel: '.$code.' Alasan: Tamu batal. Sebelumnya Lunas · Tanpa email ke tamu')
        ->and(activityRow($html, $roomRates))->toBe('10 Des 2026 09:05 Staf: Rina Resepsionis Harga & jatah kamar Hotel Satu Harga dan jatah diubah untuk 2 malam: Deluxe Garden Harga Rp400.000 · Jatah 4 · 21 Des 2026 – 22 Des 2026'
            .' Nilai lama dan baru per malam belum diatur → Rp400.000, jatah 4 (2 malam): 21–22 Des 2026')
        ->and(activityRow($html, $extrabeds))->toBe('10 Des 2026 09:05 Staf: Rina Resepsionis Harga & jatah extrabed Hotel Dua Harga dan jatah diubah untuk 1 malam: Extrabed Harga Rp100.000 · Jatah 2 · 23 Des 2026: belum diatur → Rp100.000, jatah 2')
        // Booking dan kalender hotel aktif tertaut; kalender bulan perubahannya yang dibuka.
        ->and(activityRowHtml($html, $created))->toContain('href="'.e(route('admin.bookings.show', ['code' => $code])).'"')
        ->and(activityRowHtml($html, $roomRates))->toContain('href="'.e(route('admin.rates.index', ['room' => $this->room->id, 'month' => '2026-12'])).'"')
        // Extrabed hotel lain baru tertaut setelah berganti hotel aktif.
        ->and(activityRowHtml($html, $extrabeds))->not->toContain('href=')
        // Nilai lama dan baru per malam ditampilkan komponennya, bukan sebagai daftar perubahan biasa.
        ->and(ActivityEntry::changes($roomRates))->toBe([]);
});

it('menyebut nama data setiap log dan menautkannya selama datanya masih ada', function (): void {
    $log = app(ChangeLog::class);
    $member = Member::factory()->create(['first_name' => 'Siti', 'last_name' => 'Aminah']);
    app(MemberHistory::class)->record($member, MemberEvent::Created, $this->admin, $this->hotel);
    $memberEntry = newestActivity();
    app(StaffHistory::class)->record($this->staff, StaffEvent::Updated, $this->admin, ['Posisi: Resepsionis → Pemasaran']);
    $staffEntry = newestActivity();
    app(HotelHistory::class)->record($this->other, HotelEvent::Updated, $this->admin, ['Telepon: — → 0281']);
    $hotelEntry = newestActivity();
    $account = PaymentAccount::query()->create([
        'gateway' => GatewayCode::Doku, 'hotel_id' => null, 'client_id' => 'klien', 'secret_key' => 'kunci', 'fee' => 0, 'due_minutes' => 30, 'is_active' => true,
    ]);
    app(PaymentSettingsHistory::class)->record($account, $this->admin, ['Biaya admin: Rp0 → Rp5.000']);
    $paymentEntry = newestActivity();
    $role = Role::findOrCreate('Resepsionis', 'staff');
    $log->record(PositionController::LOG, $role, $this->admin, 'updated', 'Posisi diubah', 'Resepsionis', ['Hak ditambah: Booking']);
    $positionEntry = newestActivity();
    $tier = LoyaltyTier::query()->create(['min_paid_stays' => 3, 'discount_percent' => 5, 'max_discount' => null, 'is_active' => false]);
    $log->record(LoyaltyTierController::LOG, $tier, $this->admin, 'updated', 'Tingkat diskon diubah', 'Setelah 3 kali menginap', ['Potongan: 5% → 6%']);
    $tierEntry = newestActivity();
    $promo = promoCode(['code' => 'SEMUA']);
    $log->record(PromoCodeController::LOG, $promo, $this->admin, 'updated', 'Kode promo diubah', 'SEMUA', ['Kuota: Tanpa batas → 10']);
    $promoEntry = newestActivity();
    $review = reviewFor($this->room, 5);
    $log->record(ReviewController::LOG, $review, $this->admin, 'hidden', 'Ulasan disembunyikan', $review->booking->code, [], $this->hotel->id);
    $reviewEntry = newestActivity();
    $second = reviewFor($this->room, 3);
    $leaver = Staff::factory()->create();
    $log->record(ReviewController::LOG, $second, $leaver, 'published', 'Ulasan ditampilkan', $second->booking->code, [], $this->hotel->id);
    $leaver->delete();
    $secondEntry = newestActivity();
    // Data yang sudah dihapus tetap disebut namanya, tanpa tautan.
    $gone = promoCode(['code' => 'HAPUS']);
    $log->record(PromoCodeController::LOG, $gone, $this->admin, 'deleted', 'Kode promo dihapus', 'HAPUS');
    $gone->delete();
    $goneEntry = newestActivity();
    $old = roomFor($this->hotel, ['name' => 'Standar Lama']);
    app(NightlyRates::class)->apply(app(RateSheets::class)->room($old), nightsOf('2026-12-24'), 300_000, 3, $this->staff);
    $oldRates = newestActivity();
    $log->record(RoomController::LOG, $old, $this->admin, 'deleted', 'Kamar dihapus', 'Standar Lama', [], $this->hotel->id);
    $old->delete();
    $oldRoom = newestActivity();

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/activity-log')->assertOk()->getContent();
    $time = '10 Des 2026 09:00 Staf: Ayu Admin ';
    $links = [
        [$memberEntry, route('admin.members.show', ['member' => $member->id])],
        [$staffEntry, route('admin.staff.edit', ['staff' => $this->staff->id])],
        // Data hotel diatur di halaman hotel, jadi hotel lain pun tertaut.
        [$hotelEntry, route('admin.hotels.edit', ['hotel' => $this->other->id])],
        [$paymentEntry, route('admin.payment-settings.index')],
        [$positionEntry, route('admin.positions.edit', ['position' => $role->id])],
        [$tierEntry, route('admin.loyalty-tiers.index')],
        [$promoEntry, route('admin.promo-codes.edit', ['promoCode' => $promo->id])],
        // Ulasan tampil di rincian bookingnya.
        [$reviewEntry, route('admin.bookings.show', ['code' => $review->booking->code])],
    ];

    expect(activityRow($html, $memberEntry))->toBe($time.'Member Hotel Satu Member ditambahkan; tautan untuk membuat password dikirim: Siti Aminah')
        ->and(activityRow($html, $staffEntry))->toBe($time.'Staf Seluruh grup Data akun diubah: Rina Resepsionis Posisi: Resepsionis → Pemasaran')
        ->and(activityRow($html, $hotelEntry))->toBe($time.'Hotel Hotel Dua Data hotel diubah: Hotel Dua Telepon: — → 0281')
        ->and(activityRow($html, $paymentEntry))->toBe($time.'Pembayaran Seluruh grup Pengaturan pembayaran diubah: Akun Doku untuk semua hotel Biaya admin: Rp0 → Rp5.000')
        ->and(activityRow($html, $positionEntry))->toBe($time.'Posisi Seluruh grup Posisi diubah: Resepsionis Hak ditambah: Booking')
        ->and(activityRow($html, $tierEntry))->toBe($time.'Diskon tamu berulang Seluruh grup Tingkat diskon diubah: Setelah 3 kali menginap Potongan: 5% → 6%')
        ->and(activityRow($html, $promoEntry))->toBe($time.'Kode promo Seluruh grup Kode promo diubah: SEMUA Kuota: Tanpa batas → 10')
        ->and(activityRow($html, $reviewEntry))->toBe($time.'Ulasan Hotel Satu Ulasan disembunyikan: '.$review->booking->code)
        ->and(activityRow($html, $secondEntry))->toBe('10 Des 2026 09:00 Akun yang sudah dihapus Ulasan Hotel Satu Ulasan ditampilkan: '.$second->booking->code)
        ->and(activityRow($html, $goneEntry))->toBe($time.'Kode promo Seluruh grup Kode promo dihapus: HAPUS')
        ->and(activityRow($html, $oldRates))->toBe('10 Des 2026 09:00 Staf: Rina Resepsionis Harga & jatah kamar Hotel Satu Harga dan jatah diubah untuk 1 malam: Standar Lama Harga Rp300.000 · Jatah 3 · 24 Des 2026: belum diatur → Rp300.000, jatah 3')
        ->and(activityRow($html, $oldRoom))->toBe($time.'Kamar Hotel Satu Kamar dihapus: Standar Lama');

    foreach ($links as [$entry, $url]) {
        expect(activityRowHtml($html, $entry))->toContain('href="'.e($url).'"');
    }
    foreach ([$goneEntry, $oldRates, $oldRoom] as $entry) {
        expect(activityRowHtml($html, $entry))->not->toContain('href=');
    }
});

it('menautkan data milik satu hotel hanya dari hotel aktifnya', function (): void {
    $log = app(ChangeLog::class);
    $here = bookNights($this->room, ['2026-12-20'], 1, BookingStatus::Paid);
    app(BookingHistory::class)->record($here, BookingEvent::Paid);
    $hereEntry = newestActivity();
    $otherRoom = roomFor($this->other, ['name' => 'Suite Dua']);
    $there = bookNights($otherRoom, ['2026-12-20'], 1, BookingStatus::Paid);
    app(BookingHistory::class)->record($there, BookingEvent::Paid);
    $thereEntry = newestActivity();
    $log->record(RoomController::LOG, $otherRoom, $this->admin, 'updated', 'Data kamar diubah', 'Suite Dua', ['Harga normal: Rp1 → Rp2'], $this->other->id);
    $roomEntry = newestActivity();
    $promo = promoCode(['code' => 'DUA', 'hotel_id' => $this->other->id]);
    $log->record(PromoCodeController::LOG, $promo, $this->admin, 'updated', 'Kode promo diubah', 'DUA', ['Kuota: Tanpa batas → 10'], $this->other->id);
    $promoEntry = newestActivity();
    $review = reviewFor($otherRoom, 4);
    $log->record(ReviewController::LOG, $review, $this->admin, 'published', 'Ulasan ditampilkan', $review->booking->code, [], $this->other->id);
    $reviewEntry = newestActivity();
    app(NightlyRates::class)->apply(app(RateSheets::class)->extrabeds($this->other), nightsOf('2026-12-23'), 100_000, 2, $this->admin);
    $extrabedEntry = newestActivity();
    $elsewhere = [$thereEntry, $roomEntry, $promoEntry, $reviewEntry, $extrabedEntry];

    // Hotel aktif super admin: hotel pertama.
    $html = $this->actingAs($this->admin, 'staff')->get('/admin/activity-log')->assertOk()->getContent();
    expect(activityRowHtml($html, $hereEntry))->toContain('href=');
    foreach ($elsewhere as $entry) {
        expect(activityRowHtml($html, $entry))->not->toContain('href=');
    }

    $html = $this->actingAs($this->admin, 'staff')->withSession(['admin.active_hotel_id' => $this->other->id])
        ->get('/admin/activity-log')->assertOk()->getContent();
    expect(activityRowHtml($html, $hereEntry))->not->toContain('href=')
        ->and(activityRowHtml($html, $thereEntry))->toContain('href="'.e(route('admin.bookings.show', ['code' => $there->code])).'"')
        ->and(activityRowHtml($html, $roomEntry))->toContain('href="'.e(route('admin.rooms.edit', ['room' => $otherRoom->id])).'"')
        ->and(activityRowHtml($html, $promoEntry))->toContain('href="'.e(route('admin.promo-codes.edit', ['promoCode' => $promo->id])).'"')
        ->and(activityRowHtml($html, $reviewEntry))->toContain('href="'.e(route('admin.bookings.show', ['code' => $review->booking->code])).'"')
        ->and(activityRowHtml($html, $extrabedEntry))->toContain('href="'.e(route('admin.rates.index', ['sheet' => 'extrabed', 'month' => '2026-12'])).'"');
});

it('menyaring menurut bagian, hotel, staf, dan tanggal', function (): void {
    $log = app(ChangeLog::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00'));
    $log->record(RoomController::LOG, $this->room, $this->admin, 'updated', 'Data kamar diubah', 'Deluxe Garden', ['Kapasitas: 2 orang → 3 orang'], $this->hotel->id);
    $roomHere = newestActivity();
    $this->travelTo(CarbonImmutable::parse('2026-12-05 23:30'));
    // Tamu yang kebetulan ber-ID sama dengan staf tidak ikut tersaring sebagai staf itu.
    $guest = Member::factory()->create(['id' => $this->staff->id]);
    app(BookingHistory::class)->record(bookNights($this->room, ['2026-12-21'], 1, BookingStatus::Pending, member: $guest), BookingEvent::Created, $guest);
    $guestEntry = newestActivity();
    $otherRoom = roomFor($this->other, ['name' => 'Suite Dua']);
    $log->record(RoomController::LOG, $otherRoom, $this->staff, 'updated', 'Data kamar diubah', 'Suite Dua', ['Kapasitas: 2 orang → 4 orang'], $this->other->id);
    $roomThere = newestActivity();
    app(BookingHistory::class)->record(bookNights($this->room, ['2026-12-20'], 1, BookingStatus::Paid), BookingEvent::Paid);
    $booking = newestActivity();
    $this->travelTo(CarbonImmutable::parse('2026-12-08 08:00'));
    $account = PaymentAccount::query()->create([
        'gateway' => GatewayCode::Doku, 'hotel_id' => $this->hotel->id, 'client_id' => 'klien', 'secret_key' => 'kunci', 'fee' => 0, 'due_minutes' => 30, 'is_active' => true,
    ]);
    app(PaymentSettingsHistory::class)->record($account, $this->admin, ['Batas bayar: 30 → 45 menit']);
    $payment = newestActivity();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
    app(StaffHistory::class)->record($this->staff, StaffEvent::Updated, $this->admin, ['Dinonaktifkan']);
    $staffEntry = newestActivity();
    app(HotelHistory::class)->record($this->hotel, HotelEvent::Updated, $this->staff, ['Deskripsi diubah']);
    $hotelEntry = newestActivity();

    $page = fn (string $query): string => $this->actingAs($this->admin, 'staff')->get('/admin/activity-log'.$query)->assertOk()->getContent();
    $everything = idsOf([$hotelEntry, $staffEntry, $payment, $booking, $roomThere, $guestEntry, $roomHere]);
    $filters = [
        '?area=rooms' => [$roomThere, $roomHere],
        // Hotel: termasuk catatan booking, pembayaran khusus hotel, dan data hotel; tanpa catatan seluruh grup.
        '?hotel='.$this->hotel->id => [$hotelEntry, $payment, $booking, $guestEntry, $roomHere],
        '?staff='.$this->staff->id => [$hotelEntry, $roomThere],
        // Rentang mencakup seluruh hari terakhirnya, dan tanggal yang tertukar dibalik.
        '?from=2026-12-05&to=2026-12-08' => [$payment, $booking, $roomThere, $guestEntry],
        '?from=2026-12-08&to=2026-12-05' => [$payment, $booking, $roomThere, $guestEntry],
        '?from=2026-12-08' => [$hotelEntry, $staffEntry, $payment],
        '?to=2026-12-05' => [$booking, $roomThere, $guestEntry, $roomHere],
        '?area=rooms&hotel='.$this->other->id => [$roomThere],
    ];

    // Staf nonaktif tetap bisa dipilih sebagai pelaku, dengan tandanya.
    Staff::factory()->inactive()->create(['first_name' => 'Dodi', 'last_name' => 'Lama']);
    $all = $page('');
    expect(activityIds($all))->toBe($everything)
        ->and($all)->toContain('>Dodi Lama (nonaktif)</option>')
        ->and(activityRow($all, $payment))->toBe('8 Des 2026 08:00 Staf: Ayu Admin Pembayaran Hotel Satu Pengaturan pembayaran diubah: Akun Doku khusus hotel Batas bayar: 30 → 45 menit');
    foreach ($filters as $query => $expected) {
        $html = $page($query);
        expect(activityIds($html))->toBe(idsOf($expected), $query)
            ->and($html)->toContain(count($expected).' catatan cocok dengan filter')->toContain('Hapus filter');
    }

    // Isian filter tetap terisi.
    $filtered = $page('?area=rooms&hotel='.$this->other->id.'&staff='.$this->staff->id.'&from=2026-12-05&to=2026-12-08');
    expect(activityIds($filtered))->toBe(idsOf([$roomThere]))
        ->and($filtered)->toContain('<option value="rooms" selected>')
        ->toContain('<option value="'.$this->other->id.'" selected>')
        ->toContain('<option value="'.$this->staff->id.'" selected>')
        ->toContain('name="from" type="date" value="2026-12-05"')
        ->toContain('name="to" type="date" value="2026-12-08"');
    expect($page('?area=staff&hotel='.$this->other->id))->toContain('Tidak ada catatan yang cocok dengan filter ini.');

    // Isian yang tidak sah diabaikan, termasuk tanggal yang tidak ada dan tahun lima angka.
    $invalid = $page('?area=lainnya&hotel=abc&staff=0&from=12026-01-01&to=2026-02-31');
    expect(activityIds($invalid))->toBe($everything)
        ->and($invalid)->toContain('7 catatan')->not->toContain('Hapus filter');
});

it('membagi catatan per 50 dengan saringan yang tetap terbawa', function (): void {
    $log = app(ChangeLog::class);
    $role = Role::findOrCreate('Magang', 'staff');
    foreach (range(1, 51) as $number) {
        $log->record(PositionController::LOG, $role, $this->admin, 'updated', 'Posisi diubah', 'Magang', ['Catatan '.$number]);
    }
    $log->record(RoomController::LOG, $this->room, $this->admin, 'updated', 'Data kamar diubah', 'Deluxe Garden', [], $this->hotel->id);

    $first = $this->actingAs($this->admin, 'staff')->get('/admin/activity-log?area=positions')->assertOk()->getContent();
    $second = $this->actingAs($this->admin, 'staff')->get('/admin/activity-log?area=positions&page=2')->assertOk()->getContent();

    expect(activityIds($first))->toHaveCount(50)
        ->and($first)->toContain('51 catatan cocok dengan filter')->toContain('area=positions&amp;page=2')
        ->and(activityIds($second))->toHaveCount(1)
        ->and($second)->toContain('Catatan 1</li>');
});

it('memberi label setiap log yang ditulis aplikasi', function (): void {
    $logs = [];
    foreach (File::allFiles(app_path()) as $file) {
        preg_match_all("/const string LOG = '([^']+)';/", $file->getContents(), $matches);
        array_push($logs, ...$matches[1]);
    }
    sort($logs);
    $labelled = array_keys(ActivityEntry::AREAS);
    sort($labelled);

    expect($logs)->toBe($labelled);
});
