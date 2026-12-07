<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\BedType;
use App\Domain\Catalog\Event;
use App\Domain\Catalog\Facility;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Package;
use App\Domain\Catalog\Promo;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelContent;
use App\Domain\Hotel\Slider;
use App\Domain\Inventory\RoomRate;
use App\Domain\Member\Member;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Promotion\BookingDiscountType;
use App\Domain\Staff\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixture;

beforeEach(function (): void {
    // Laporan impor ditulis di disk local; dipalsukan supaya tidak menumpuk di storage sungguhan.
    Storage::fake('local');
    LegacyFixture::create();
    $this->artisan('legacy:import', ['--cutover' => '2026-09-14'])->assertSuccessful();
});

afterEach(function (): void {
    LegacyFixture::drop();
});

it('menyimpan laporan impor di disk local', function (): void {
    $reports = Storage::disk('local')->files('legacy-import');

    expect($reports)->toHaveCount(1)
        ->and($reports[0])->toStartWith('legacy-import/laporan-')
        ->and(json_decode((string) Storage::disk('local')->get($reports[0]), true))->toMatchArray(['cutover' => '2026-09-14']);

    // Perintahnya menyebut letak laporan itu.
    $this->artisan('legacy:import', ['--cutover' => '2026-09-14'])
        ->expectsOutputToContain('Laporan lengkap: '.Storage::disk('local')->path('legacy-import/laporan-'))
        ->assertSuccessful();
});

it('mengimpor hotel dan domainnya, tanpa entri semu dan tanpa fina, nama lama hotel Viena yang dihapus saat cutover', function (): void {
    expect(Hotel::query()->pluck('code', 'id')->all())->toBe([1 => 'DM', 5 => 'VIENA'])
        ->and(DB::table('hotel_domains')->orderBy('host')->pluck('hotel_id', 'host')->all())->toBe([
            'lima.example.test' => 5,
            'satu.example.test' => 1,
        ])
        ->and(Hotel::query()->findOrFail(1)->offers_pickup)->toBeTrue()
        ->and(Hotel::query()->findOrFail(1)->extrabed_default_price)->toBe(200000);
});

it('mengubah nama akun media sosial menjadi alamat profil dan membuang tautan tanpa halaman profil', function (): void {
    expect(Hotel::query()->findOrFail(1)->social_links)->toBe([
        'instagram' => ['url' => 'https://instagram.example/satu', 'label' => '@satu'],
    ])->and(Hotel::query()->findOrFail(5)->social_links)->toBe([
        'twitter' => ['url' => 'https://x.com/HotelLima', 'label' => null],
        'instagram' => ['url' => 'https://www.instagram.com/hotellima.official/', 'label' => 'hotellima.official'],
    ]);
});

it('mengimpor staf tanpa password, dengan role dan hotelnya', function (): void {
    $admin = Staff::query()->findOrFail(1);
    $editor = Staff::query()->findOrFail(2);

    expect(Staff::query()->whereNotNull('password')->count())->toBe(0)
        ->and($admin->email)->toBe('staf1@example.test')
        ->and($admin->isSuperAdmin())->toBeTrue()
        ->and($editor->isSuperAdmin())->toBeFalse()
        ->and($editor->getAllPermissions()->pluck('name')->sort()->values()->all())->toBe(['gallery.manage', 'promos.manage'])
        ->and($editor->hotels()->pluck('hotels.id')->all())->toBe([1]);
});

it('menggabungkan email ganda ke akun dengan booking lunas terbanyak', function (): void {
    $primary = Member::query()->findOrFail(2);

    expect(Member::query()->orderBy('id')->pluck('id')->all())->toBe([2, 3, 4, 5, 6])
        ->and($primary->email)->toBe('tamu@example.test')
        // Akun utama tidak punya password, jadi hash milik baris yang digabung dibawa.
        ->and($primary->legacy_password)->toBe(str_repeat('a', 32))
        ->and($primary->phone)->toBeNull()
        ->and($primary->accepts_marketing)->toBeFalse()
        ->and($primary->socialAccounts()->orderBy('provider_user_id')->pluck('provider_user_id')->all())->toBe(['google-1', 'google-2'])
        // Booking milik baris yang digabung pindah ke akun utama.
        ->and(Booking::query()->findOrFail(11)->member_id)->toBe(2);
});

it('tidak menautkan ID Google yang tercatat di beberapa member dengan email berbeda', function (): void {
    expect(DB::table('member_social_accounts')->where('provider_user_id', 'google-ganda')->exists())->toBeFalse()
        ->and(Member::query()->findOrFail(5)->socialAccounts()->count())->toBe(0)
        ->and(Member::query()->findOrFail(6)->socialAccounts()->count())->toBe(0);

    $this->artisan('legacy:import', ['--cutover' => '2026-09-14'])
        ->expectsOutputToContain('ID Google tercatat di beberapa member; tidak ditautkan')
        ->assertSuccessful();
});

it('tidak membawa akun Facebook dan tetap mengimpor member tanpa email', function (): void {
    expect(DB::table('member_social_accounts')->where('provider', '!=', 'google')->count())->toBe(0)
        ->and(Member::query()->findOrFail(3)->legacy_password)->toBeNull()
        ->and(Member::query()->findOrFail(4)->email)->toBeNull()
        ->and(Member::query()->findOrFail(4)->email_verified_at)->toBeNull();
});

it('mengubah sisa lama menjadi jatah, sehingga sisa yang dihitung tetap sama', function (): void {
    $rates = RoomRate::query()->where('room_id', 1)->orderBy('date')->get()->mapWithKeys(
        fn (RoomRate $rate): array => [$rate->date->toDateString() => [$rate->price, $rate->allotment]],
    );

    // 20 Sep: sisa lama 3 + 2 kamar terjual (booking lunas). Booking kedaluwarsa tidak dihitung.
    // 21 Sep: baris ganda, yang terbaru dipakai (harga 450.000, sisa 2) + 2 kamar terjual.
    // 22 Sep tidak lengkap dan tahun 2050 di luar jendela, jadi keduanya tidak diimpor.
    expect($rates->all())->toBe([
        '2026-09-20' => [400000, 5],
        '2026-09-21' => [450000, 4],
    ])
        // Sisa negatif dianggap 0.
        ->and(RoomRate::query()->where('room_id', 2)->value('allotment'))->toBe(0)
        ->and(DB::table('extrabed_rates')->count())->toBe(1);
});

it('mengurutkan kamar dari kolom sorting lama', function (): void {
    expect(Room::query()->where('hotel_id', 1)->orderBy('sort_order')->pluck('id')->all())->toBe([2, 1])
        ->and(Room::query()->findOrFail(2)->is_smoking)->toBeTrue()
        ->and(Room::query()->findOrFail(1)->includes_breakfast)->toBeTrue();
});

it('mengimpor booking lunas dengan kamar, malam, dan tagihannya', function (): void {
    $booking = Booking::query()->with(['rooms', 'nights', 'payments'])->findOrFail(10);

    expect($booking->code)->toBe('DM-00010')
        ->and($booking->status)->toBe(BookingStatus::Paid)
        ->and($booking->guest_name)->toBe('Tamu Utama')
        ->and($booking->guest_email)->toBe('tamu@example.test')
        ->and($booking->room_subtotal)->toBe(800000)
        ->and($booking->pickup_point?->value)->toBe('station')
        ->and($booking->rooms->first()->subtotal)->toBe(800000)
        ->and($booking->nights->pluck('quantity')->all())->toBe([2, 2])
        ->and($booking->payments->first()->invoice_number)->toBe('DM-00010')
        ->and($booking->payments->first()->amount)->toBe(800000);
});

it('memberi akhiran pada kode ganda dan menyimpan nomor invoice aslinya', function (): void {
    $booking = Booking::query()->with(['rooms', 'payments'])->findOrFail(11);

    expect($booking->code)->toBe('DM-00010-2')
        ->and($booking->status)->toBe(BookingStatus::Expired)
        ->and($booking->rooms->first()->bed_type)->toBe(BedType::Single)
        ->and($booking->payments->first()->invoice_number)->toBe('DM-00010-2')
        ->and($booking->payments->first()->gateway_reference)->toBe('DM-00010');
});

it('mengimpor baris tertinggal sebagai gagal tanpa kamar dan tanpa tagihan', function (): void {
    $booking = Booking::query()->withCount(['rooms', 'payments'])->findOrFail(12);

    expect($booking->status)->toBe(BookingStatus::Failed)
        ->and($booking->check_in_date->toDateString())->toBe('2026-09-03')
        ->and($booking->check_out_date->toDateString())->toBe('2026-09-04')
        ->and($booking->rooms_count)->toBe(0)
        ->and($booking->payments_count)->toBe(0);
});

it('membuat ulang kamar yang sudah dihapus sebagai baris terhapus', function (): void {
    $booking = Booking::query()->with(['rooms', 'discounts', 'payments'])->findOrFail(13);

    expect(Room::query()->find(99))->toBeNull()
        ->and(Room::query()->withTrashed()->findOrFail(99)->trashed())->toBeTrue()
        ->and($booking->rooms->first()->room_id)->toBe(99)
        // Jenis tempat tidur kosong di detail: diambil dari kamarnya.
        ->and($booking->rooms->first()->bed_type)->toBe(BedType::Double)
        ->and($booking->expires_at)->toBeNull()
        ->and($booking->discounts->first()->type)->toBe(BookingDiscountType::LegacyVoucher)
        ->and($booking->discounts->first()->amount)->toBe(50000)
        ->and($booking->room_subtotal)->toBe(350000)
        ->and($booking->payments->first()->invoice_number)->toBeNull();
});

it('tidak mengimpor detail yatim', function (): void {
    expect(DB::table('booking_rooms')->orderBy('id')->pluck('id')->all())->toBe([100, 101, 102]);
});

it('menyimpan kredensial pembayaran terenkripsi', function (): void {
    expect(DB::table('payment_accounts')->value('secret_key'))->not->toContain('RAHASIA-TIRUAN')
        ->and(PaymentAccount::query()->firstOrFail()->secret_key)->toBe('RAHASIA-TIRUAN')
        ->and(PaymentAccount::query()->firstOrFail()->due_minutes)->toBe(30);
});

it('bisa dijalankan ulang tanpa menggandakan baris dan tanpa menghapus password baru', function (): void {
    $count = fn (): array => array_map(
        fn (string $table): int => DB::table($table)->count(),
        ['hotels', 'hotel_domains', 'staff', 'hotel_staff', 'members', 'member_social_accounts', 'rooms', 'room_rates',
            'bookings', 'booking_rooms', 'booking_nights', 'payments', 'booking_discounts', 'model_has_roles'],
    );

    $before = $count();

    Staff::query()->findOrFail(1)->forceFill(['password' => 'password-baru-staf'])->save();
    Member::query()->findOrFail(2)->forceFill(['password' => 'password-baru-member'])->save();

    $this->artisan('legacy:import', ['--cutover' => '2026-09-14'])->assertSuccessful();

    expect($count())->toBe($before)
        ->and(Staff::query()->findOrFail(1)->password)->not->toBeNull()
        ->and(Member::query()->findOrFail(2)->password)->not->toBeNull()
        ->and(Payment::query()->count())->toBe(3);
});

it('berhenti dengan pesan jelas bila struktur database lama tidak sesuai', function (): void {
    DB::connection('legacy')->statement('ALTER TABLE reservasi DROP COLUMN transaction_id');

    $this->artisan('legacy:import')
        ->expectsOutputToContain('kolom reservasi.transaction_id')
        ->assertFailed();
});

it('menggabungkan teks beranda dua bahasa menjadi satu baris per hotel', function (): void {
    $content = HotelContent::query()->where('hotel_id', 1)->firstOrFail();

    expect(HotelContent::query()->count())->toBe(1)
        ->and($content->overview_title)->toBe(['id' => 'Selamat datang', 'en' => 'Welcome'])
        // Terjemahan yang kosong tidak disimpan.
        ->and($content->overview_description)->toBe(['en' => 'About us'])
        ->and($content->section_titles)->toBe(['gallery' => ['id' => 'Galeri', 'en' => 'Gallery'], 'news' => ['id' => 'Berita']]);
});

it('mengimpor slider, fasilitas, paket, dan event milik hotel yang ada', function (): void {
    expect(Slider::query()->orderBy('id')->pluck('sort_order', 'id')->all())->toBe([1 => 1, 2 => 2])
        ->and(Slider::query()->findOrFail(1)->title)->toBe(['id' => 'Menginap', 'en' => 'Stay'])
        ->and(Slider::query()->findOrFail(2)->title)->toBeNull()
        ->and(Facility::query()->findOrFail(1)->only(['name', 'description', 'sort_order']))
        ->toBe(['name' => 'Kolam renang', 'description' => 'Buka setiap hari', 'sort_order' => 2])
        ->and(Package::query()->count())->toBe(1)
        ->and(Promo::query()->count())->toBe(0)
        ->and(Event::query()->findOrFail(1)->starts_on?->toDateString())->toBe('2026-12-31')
        // Staf pembuatnya tidak ada di data lama, jadi dikosongkan.
        ->and(Event::query()->findOrFail(1)->created_by)->toBeNull();
});

it('mengubah HTML editor lama menjadi teks biasa, dengan baris dan paragraf tetap ada', function (): void {
    expect(Room::query()->findOrFail(1)->description)->toBe("Standard 2 Bed (Room Only)\nLuas Kamar 20m")
        // Teks tanpa tag tidak diubah.
        ->and(Room::query()->findOrFail(2)->description)->toBe("Kamar luas\r\nBalkon & taman")
        ->and(Event::query()->findOrFail(1)->content)->toBe("Acara malam tahun baru\n\nMulai pukul 19.00")
        ->and(Package::query()->findOrFail(1)->description)->toBe("Ruang rapat\nMakan siang")
        ->and(Hotel::query()->findOrFail(1)->description)->toBe('Hotel di pusat kota.')
        ->and(Slider::query()->findOrFail(1)->description)->toBe(['id' => "Kamar nyaman\ndi pusat kota", 'en' => 'Cozy rooms'])
        // Deskripsi yang hanya berisi tag menjadi kosong.
        ->and(GalleryItem::query()->findOrFail(1)->description)->toBeNull();
});

it('tidak mengimpor baris galeri yang nama berkas gambarnya bisa dijalankan sebagai skrip', function (): void {
    expect(GalleryItem::query()->find(3))->toBeNull();

    $this->artisan('legacy:import', ['--cutover' => '2026-09-14'])
        ->expectsOutputToContain('nama berkas gambar berekstensi yang bisa dijalankan')
        ->assertSuccessful();
});

it('menyusun kategori galeri dengan induknya dan mengambil hotel foto dari kategorinya', function (): void {
    expect(GalleryCategory::query()->orderBy('id')->pluck('parent_id', 'id')->all())->toBe([1 => 2, 2 => null, 3 => null])
        ->and(GalleryItem::query()->pluck('id')->all())->toBe([1])
        ->and(GalleryItem::query()->findOrFail(1)->hotel_id)->toBe(1)
        ->and(GalleryItem::query()->findOrFail(1)->description)->toBeNull();
});
