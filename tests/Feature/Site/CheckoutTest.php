<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\PickupPoint;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Member\Member;
use App\Domain\Payment\PaymentStatus;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['dominicgroups.test']]);
    $this->hotel = Hotel::factory()->withDomain('satu.dominicgroups.test')->create(['name' => 'Hotel Satu', 'code' => 'DM', 'offers_pickup' => true]);
    $this->base = 'http://satu.dominicgroups.test';
    $this->checkIn = CarbonImmutable::today()->addDays(10);
    $this->room = roomFor($this->hotel, ['name' => 'Deluxe Twin', 'capacity' => 2, 'allows_extrabed' => true]);
    ratesFrom($this->room, $this->checkIn, [300_000, 350_000], allotment: 2);
    $this->member = Member::factory()->create(['first_name' => 'Siti', 'last_name' => 'Aminah', 'phone' => null]);
});

/**
 * Alamat halaman checkout untuk kamar uji, dua malam, dua tamu, satu kamar.
 *
 * @param  array<string, mixed>  $extra
 */
function checkoutUrl(object $test, array $extra = []): string
{
    return $test->base.'/checkout?'.http_build_query(['room' => $test->room->id, 'check_in' => $test->checkIn->toDateString(),
        'nights' => 2, 'guests' => 2, 'rooms' => 1] + $extra);
}

/**
 * Isian formulir checkout yang benar.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function checkoutForm(object $test, array $overrides = []): array
{
    return $overrides + [
        'room' => $test->room->id,
        'check_in' => $test->checkIn->toDateString(),
        'nights' => 2,
        'guests' => 2,
        'rooms' => 1,
        'extrabeds' => 0,
        'guest_name' => 'Siti Aminah',
        'phone' => '0812 3456 7890',
        'pickup_point' => '',
        'special_request' => 'Tiba sekitar pukul 21.00',
        'expected_amount' => 650_000,
    ];
}

it('menautkan detail kamar ke checkout hanya bila kamar tersedia', function (): void {
    $query = '?check_in='.$this->checkIn->toDateString().'&nights=2&guests=2&rooms=1';

    $this->get($this->base.'/rooms/'.$this->room->urlKey().$query)
        ->assertSee('Pesan kamar ini')
        ->assertSee('href="'.e(checkoutUrl($this)).'"', false);

    $this->get($this->base.'/rooms/'.$this->room->urlKey().str_replace('rooms=1', 'rooms=3', $query))
        ->assertSee('Habis untuk tanggal ini.')
        ->assertDontSee('Pesan kamar ini');
});

it('meminta tamu masuk lalu mengembalikannya ke checkout', function (): void {
    $this->get(checkoutUrl($this))->assertRedirect($this->base.'/login');

    // Laravel menyimpan alamat tujuan dengan parameter yang diurutkan.
    $this->post($this->base.'/login', ['email' => $this->member->email, 'password' => 'password'])
        ->assertRedirect($this->base.'/checkout?check_in='.$this->checkIn->toDateString().'&guests=2&nights=2&room='.$this->room->id.'&rooms=1');
});

it('meminta verifikasi email sebelum memesan', function (): void {
    $member = Member::factory()->create(['email_verified_at' => null]);

    $this->actingAs($member, 'member')->get(checkoutUrl($this))
        ->assertOk()
        ->assertSee('Verifikasi email Anda dulu')
        ->assertSee('action="'.$this->base.'/email/verification-notification"', false)
        ->assertDontSee('action="'.$this->base.'/checkout"', false);

    $this->actingAs($member, 'member')->post($this->base.'/checkout', checkoutForm($this))
        ->assertRedirect(checkoutUrl($this, ['extrabeds' => 0]));

    expect(Booking::query()->count())->toBe(0);
});

it('menampilkan rincian harga dari server dan formulir checkout', function (): void {
    $this->actingAs($this->member, 'member')->get(checkoutUrl($this))
        ->assertOk()
        ->assertSee('<title>Pesan kamar — Hotel Satu</title>', false)
        ->assertSeeInOrder(['Ringkasan pesanan', 'Deluxe Twin', 'Hotel Satu', '2 malam · 2 tamu · 1 kamar',
            'Rp300.000', 'Rp350.000', 'Kamar (1 kamar, 2 malam)', 'Rp650.000', 'Total bayar', 'Rp650.000'])
        ->assertSee('value="Siti Aminah"', false)
        ->assertSee('name="expected_amount" value="650000"', false)
        ->assertSee('Pesan dan bayar Rp650.000')
        ->assertSee('Penjemputan')
        ->assertSee('Extrabed tidak tersedia untuk tanggal ini.')
        ->assertSee('Bayar dalam 30 menit setelah memesan.');
});

it('menawarkan extrabed per malam dan menghitung ulang rincian', function (): void {
    foreach ([75_000, 90_000] as $offset => $price) {
        ExtrabedRate::query()->create(['hotel_id' => $this->hotel->id, 'date' => $this->checkIn->addDays($offset)->toDateString(), 'price' => $price, 'allotment' => 3]);
    }

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this))
        ->assertSee('Rp165.000 per extrabed untuk 2 malam.')
        // Paling banyak sisa extrabed terkecil di antara semua malam.
        ->assertSee('<option value="3"', false)
        ->assertDontSee('<option value="4"', false);

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this, ['extrabeds' => 2]))
        ->assertSeeInOrder(['Extrabed (2, 2 malam)', 'Rp330.000', 'Total bayar', 'Rp980.000'])
        ->assertSee('name="extrabeds" value="2"', false)
        ->assertSee('name="expected_amount" value="980000"', false);

    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this, ['extrabeds' => 2, 'expected_amount' => 980_000]));

    expect(Booking::query()->sole()->extrabed_total)->toBe(330_000);
});

it('membuat booking lalu membawa tamu ke halaman bayar, dan menjadi lunas setelah dibayar', function (): void {
    $response = $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this, ['pickup_point' => 'station']));

    $booking = Booking::query()->sole();
    $response->assertRedirect($this->base.'/payments/fake/'.$booking->code);

    expect($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->pickup_point)->toBe(PickupPoint::Station)
        ->and($booking->special_request)->toBe('Tiba sekitar pukul 21.00')
        // Telepon dari checkout ikut tersimpan ke profil yang belum punya telepon (B-08).
        ->and($this->member->refresh()->phone)->toBe('0812 3456 7890');

    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$booking->code)
        ->assertOk()
        ->assertSee('Menunggu pembayaran')
        ->assertSee('href="'.$this->base.'/payments/fake/'.$booking->code.'"', false)
        ->assertSee('Sudah membayar? Status pesanan diperbarui otomatis dalam beberapa menit.')
        ->assertSeeInOrder(['Deluxe Twin × 1', 'Stasiun kereta', 'Siti Aminah', '0812 3456 7890', 'Tiba sekitar pukul 21.00', 'Total bayar', 'Rp650.000']);

    $this->actingAs($this->member, 'member')->get($this->base.'/payments/fake/'.$booking->code)
        ->assertOk()
        ->assertSee('Pembayaran tiruan')
        ->assertSee('Rp650.000');

    $this->actingAs($this->member, 'member')->post($this->base.'/payments/fake/'.$booking->code, ['result' => 'paid'])
        ->assertRedirect($this->base.'/bookings/'.$booking->code);

    expect($booking->refresh()->status)->toBe(BookingStatus::Paid);
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$booking->code)
        ->assertSee('Lunas')
        ->assertDontSee('Bayar sekarang')
        ->assertDontSee('Sudah membayar?');
});

it('menggagalkan booking dari halaman bayar tiruan', function (): void {
    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this));
    $booking = Booking::query()->sole();

    $this->actingAs($this->member, 'member')->post($this->base.'/payments/fake/'.$booking->code, ['result' => 'failed']);

    expect($booking->refresh()->status)->toBe(BookingStatus::Failed)
        ->and($booking->payments()->sole()->status)->toBe(PaymentStatus::Failed);
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$booking->code)->assertSee('Gagal');
});

it('tidak menawarkan atau menyimpan penjemputan di hotel yang tidak menyediakannya', function (): void {
    $this->hotel->update(['offers_pickup' => false]);

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this))->assertDontSee('Penjemputan');
    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this, ['pickup_point' => 'terminal']));

    expect(Booking::query()->sole()->pickup_point)->toBeNull();
});

it('memeriksa telepon dan tanggal check-in', function (): void {
    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this, ['phone' => '0812 345 678']))
        ->assertSessionHasErrors(['phone' => 'Nomor telepon minimal 11 digit.']);

    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this, ['check_in' => today()->subDay()->toDateString()]))
        ->assertSessionHasErrors(['check_in' => 'Tanggal check-in sudah lewat. Cari kamar lagi untuk tanggal lain.']);

    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this, ['guest_name' => ' ']))
        ->assertSessionHasErrors(['guest_name' => 'Nama tamu wajib diisi.']);

    expect(Booking::query()->count())->toBe(0);
});

it('mengembalikan tamu ke rincian terbaru bila harga berubah', function (): void {
    $this->actingAs($this->member, 'member')->from(checkoutUrl($this))->post($this->base.'/checkout', checkoutForm($this, ['expected_amount' => 600_000]))
        ->assertRedirect(checkoutUrl($this, ['extrabeds' => 0]))
        ->assertSessionHas('checkout_error', 'Harga berubah sejak halaman ini dibuka. Periksa rincian terbaru, lalu pesan lagi.');

    expect(Booking::query()->count())->toBe(0);

    $this->actingAs($this->member, 'member')->withSession(['checkout_error' => 'Harga berubah sejak halaman ini dibuka. Periksa rincian terbaru, lalu pesan lagi.'])
        ->get(checkoutUrl($this))
        ->assertSee('Harga berubah sejak halaman ini dibuka.');
});

it('memberi tahu bila kamar habis saat dipesan', function (): void {
    bookNights($this->room, [$this->checkIn->toDateString()], 2, BookingStatus::Pending);

    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this))
        ->assertSessionHas('checkout_error', 'Kamar ini sudah habis untuk tanggal ini. Pilih kamar atau tanggal lain.');

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this))
        ->assertSee('Kamar ini sudah habis untuk tanggal ini.')
        ->assertDontSee('action="'.$this->base.'/checkout"', false);

    expect(Booking::query()->count())->toBe(1);
});

it('menolak checkout bila pembayaran belum diatur, dan menutup halaman bayar tiruan', function (): void {
    config(['payment.gateway' => 'doku']);

    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this))
        ->assertSessionHas('checkout_error', 'Pembayaran online sedang tidak bisa dibuat. Coba lagi beberapa saat lagi.');

    expect(Booking::query()->count())->toBe(0);
    $this->actingAs($this->member, 'member')->get($this->base.'/payments/fake/DM-ABCDEF')->assertNotFound();
});

it('hanya menampilkan booking dan halaman bayarnya kepada pemiliknya, di situs hotelnya', function (): void {
    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this));
    $code = Booking::query()->sole()->code;
    $other = Member::factory()->create();
    Hotel::factory()->withDomain('dua.dominicgroups.test')->create();

    $this->actingAs($other, 'member')->get($this->base.'/bookings/'.$code)->assertNotFound();
    $this->actingAs($other, 'member')->get($this->base.'/payments/fake/'.$code)->assertNotFound();
    $this->actingAs($other, 'member')->post($this->base.'/payments/fake/'.$code, ['result' => 'paid'])->assertNotFound();
    $this->actingAs($this->member, 'member')->get('http://dua.dominicgroups.test/bookings/'.$code)->assertNotFound();
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/DM-ZZZZZZ')->assertNotFound();

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Pending);
});

it('menjawab 404 untuk checkout tanpa pencarian atau dengan kamar hotel lain', function (): void {
    $foreign = roomFor(Hotel::factory()->withDomain('dua.dominicgroups.test')->create(), ['name' => 'Kamar Hotel Lain']);

    $this->actingAs($this->member, 'member')->get($this->base.'/checkout?room='.$this->room->id)->assertNotFound();
    $this->actingAs($this->member, 'member')->get(str_replace('room='.$this->room->id, 'room='.$foreign->id, checkoutUrl($this)))->assertNotFound();
});

// Potongan

it('memakai kode promo di checkout lalu menyimpannya di booking', function (): void {
    promoCode(['code' => 'HEMAT50']);

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this, ['promo' => 'hemat50']))
        ->assertOk()
        ->assertSee('value="HEMAT50"', false)
        ->assertSee('Kode HEMAT50 dipakai: potongan Rp50.000.')
        ->assertSeeInOrder(['Kamar (1 kamar, 2 malam)', 'Rp650.000', 'Potongan kode HEMAT50', '−Rp50.000', 'Total bayar', 'Rp600.000'])
        ->assertSee('name="promo_code" value="HEMAT50"', false)
        ->assertSee('name="expected_amount" value="600000"', false)
        ->assertSee('href="'.e(checkoutUrl($this, ['extrabeds' => 0])).'"', false);

    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this, ['promo_code' => 'HEMAT50', 'expected_amount' => 600_000]));
    $booking = Booking::query()->sole();

    expect($booking->discount_total)->toBe(50_000);
    $this->actingAs($this->member, 'member')->get($this->base.'/bookings/'.$booking->code)
        ->assertSeeInOrder(['Potongan kode HEMAT50', '−Rp50.000', 'Total bayar', 'Rp600.000']);
});

it('menjelaskan kode promo yang tidak bisa dipakai tanpa mengubah total', function (): void {
    promoCode(['code' => 'MINIMAL', 'min_spend' => 1_000_000]);

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this, ['promo' => 'salah']))
        ->assertSee('Kode promo tidak ditemukan.')
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('name="expected_amount" value="650000"', false)
        ->assertDontSee('name="promo_code"', false)
        ->assertSee('Hapus kode');

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this, ['promo' => 'minimal']))
        ->assertSee('Kode promo ini berlaku untuk pesanan minimal Rp1.000.000.');
});

it('memberi potongan tamu berulang otomatis, dan kode promo hanya dipakai bila lebih besar', function (): void {
    provisionalLoyaltyTier();
    pastPaidStays($this->member, $this->room, 3);
    promoCode(['code' => 'HEMAT20', 'discount_value' => 20_000]);
    promoCode(['code' => 'HEMAT50']);

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this))
        ->assertSee('Anda mendapat potongan tamu berulang 5% karena sudah 3 kali menginap.')
        ->assertSeeInOrder(['Potongan tamu berulang 5%', '−Rp32.500', 'Total bayar', 'Rp617.500']);

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this, ['promo' => 'HEMAT20']))
        ->assertSee('Potongan tamu berulang Anda lebih besar, jadi kode ini tidak dipakai.')
        ->assertDontSee('name="promo_code"', false)
        ->assertSee('name="expected_amount" value="617500"', false);

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this, ['promo' => 'HEMAT50']))
        ->assertSee('Kode HEMAT50 dipakai: potongan Rp50.000.')
        ->assertSee('name="expected_amount" value="600000"', false);
});

it('memberi tahu bila kode promo habis saat dipesan', function (): void {
    $promo = promoCode(['code' => 'HEMAT50', 'quota' => 1]);
    usePromo(bookNights($this->room, [$this->checkIn->addDays(5)->toDateString()], 1, BookingStatus::Pending), $promo);

    $this->actingAs($this->member, 'member')->post($this->base.'/checkout', checkoutForm($this, ['promo_code' => 'HEMAT50', 'expected_amount' => 600_000]))
        ->assertRedirect(checkoutUrl($this, ['extrabeds' => 0, 'promo' => 'HEMAT50']))
        ->assertSessionHas('checkout_error', 'Kode promo tidak lagi bisa dipakai. Lihat keterangannya di bagian kode promo, lalu pesan lagi.');

    $this->actingAs($this->member, 'member')->get(checkoutUrl($this, ['extrabeds' => 0, 'promo' => 'HEMAT50']))
        ->assertSee('Kuota kode promo ini sudah habis.');

    expect(Booking::query()->where('member_id', $this->member->id)->count())->toBe(0);
});
