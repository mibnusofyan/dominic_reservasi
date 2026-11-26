<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Payment\Doku\DokuSignature;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Payment\PaymentSettingsHistory;
use App\Domain\Payment\PaymentTerms;
use App\Domain\Staff\Staff;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/*
 * Kredensial dan akun Doku di halaman Pembayaran. Kredensial baru dicoba ke Doku sebelum disimpan, dan nilainya tidak
 * pernah tampil, tercatat di jejak, atau tersimpan di sesi.
 */

beforeEach(function (): void {
    $this->freezeSecond();
    config(['tenancy.landing_hosts' => ['localhost']]);
    $this->admin = Staff::factory()->superAdmin()->create(['first_name' => 'Admin', 'last_name' => 'Utama']);
    $this->hotel = Hotel::factory()->create(['name' => 'Hotel Satu']);
    $this->other = Hotel::factory()->create(['name' => 'Hotel Dua']);
    $this->account = PaymentAccount::query()->create([
        'gateway' => GatewayCode::Doku, 'hotel_id' => null, 'client_id' => 'MCH-LAMA-0001', 'secret_key' => 'SK-lama-rahasia',
        'fee' => 0, 'due_minutes' => 30, 'is_active' => true,
    ]);
});

/**
 * Jawaban Doku untuk cek status nomor tagihan uji; bawaannya "tidak ditemukan", artinya kredensial diterima.
 */
function dokuCredentialAnswer(int $status = 404, string $code = 'data_not_found'): void
{
    Http::fake(['api-sandbox.doku.com/orders/v1/status/*' => Http::response(['error' => ['code' => $code, 'type' => 'uji', 'message' => 'uji']], $status)]);
}

/**
 * @return list<string>
 */
function paymentSettingsEvents(): array
{
    return Activity::query()->inLog(PaymentSettingsHistory::LOG)->orderBy('id')->pluck('event')->all();
}

/**
 * Isi kartu satu akun, atau kartu akun baru, di halaman Pembayaran.
 */
function paymentCard(string $html, string $id): string
{
    return Str::before(Str::after($html, 'id="'.$id.'"'), '</section>');
}

it('mengganti kredensial setelah Doku menerimanya, tanpa mencatat nilainya', function (): void {
    dokuCredentialAnswer();
    $url = '/admin/payment-settings/'.$this->account->id.'/credentials';
    $form = ['form' => 'credentials-'.$this->account->id, 'client_id' => 'MCH-LAMA-0001', 'secret_key' => 'SK-baru-rahasia'];

    $this->actingAs($this->admin, 'staff')->put($url, $form)
        ->assertRedirect(route('admin.payment-settings.index').'#akun-'.$this->account->id)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Kredensial Doku diganti. Doku menerimanya.');

    expect($this->account->fresh())
        ->client_id->toBe('MCH-LAMA-0001')
        ->secret_key->toBe('SK-baru-rahasia');

    // Dicoba dengan kredensial baru: cek status bertanda tangan, tanpa Digest, untuk nomor tagihan acak.
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        expect($request->method())->toBe('GET')
            ->and($request->url())->toStartWith('https://api-sandbox.doku.com/')
            ->and($path)->toMatch('~^/orders/v1/status/UJI-KREDENSIAL-[A-Z0-9]{12}$~')
            ->and($request->header('Client-Id'))->toBe(['MCH-LAMA-0001'])
            ->and($request->header('Signature'))->toBe([DokuSignature::make('MCH-LAMA-0001', $request->header('Request-Id')[0] ?? '',
                $request->header('Request-Timestamp')[0] ?? '', $path, null, 'SK-baru-rahasia')]);

        return true;
    });

    $entry = Activity::query()->inLog(PaymentSettingsHistory::LOG)->sole();
    expect($entry)
        ->event->toBe('credentials')
        ->description->toBe('Kredensial Doku diganti')
        ->causer_id->toBe($this->admin->id)
        ->subject_id->toBe($this->account->id)
        ->and($entry->getProperty('changes'))->toBe(['Secret key diganti'])
        ->and((string) json_encode($entry->properties))->not->toContain('MCH-')->not->toContain('rahasia');

    // Mengganti keduanya, lalu client ID saja, beberapa menit kemudian.
    $first = now()->translatedFormat('j F Y, H:i');
    $this->travel(5)->minutes();
    $this->actingAs($this->admin, 'staff')->put($url, ['client_id' => 'MCH-BARU-0002', 'secret_key' => 'SK-ketiga-rahasia'] + $form);
    $this->actingAs($this->admin, 'staff')->put($url, ['client_id' => 'MCH-BARU-0003', 'secret_key' => 'SK-ketiga-rahasia'] + $form);
    expect(Activity::query()->inLog(PaymentSettingsHistory::LOG)->orderBy('id')->get()->map(fn (Activity $item): mixed => $item->getProperty('changes'))->all())
        ->toBe([['Secret key diganti'], ['Client ID dan secret key diganti'], ['Client ID diganti']])
        ->and($this->account->fresh())
        ->client_id->toBe('MCH-BARU-0003')
        ->secret_key->toBe('SK-ketiga-rahasia');

    // Kredensial yang sama tetap dicoba, tetapi tidak mengubah atau mencatat apa pun.
    $this->actingAs($this->admin, 'staff')->put($url, ['client_id' => 'MCH-BARU-0003', 'secret_key' => 'SK-ketiga-rahasia'] + $form)
        ->assertSessionHas('status', 'Kredensial ini diterima Doku dan sama dengan yang tersimpan, jadi tidak ada yang diubah.');
    expect(paymentSettingsEvents())->toBe(['credentials', 'credentials', 'credentials']);
    Http::assertSentCount(4);

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')
        ->assertOk()
        ->assertSeeInOrder(['Riwayat perubahan', 'Kredensial Doku diganti, akun semua hotel', 'Client ID diganti', 'Admin Utama'])
        ->assertDontSee('MCH-BARU')
        ->assertDontSee('rahasia')
        ->getContent();
    // Yang tampil penggantian terakhir.
    expect(paymentCard($html, 'akun-'.$this->account->id))->toContain('Terakhir diatur '.now()->translatedFormat('j F Y, H:i').' oleh Admin Utama.')
        ->not->toContain('Terakhir diatur '.$first);

    $this->actingAs($this->admin, 'staff')->get('/admin/activity-log')
        ->assertOk()
        ->assertSeeInOrder(['Kredensial Doku diganti', 'Client ID diganti']);
});

it('tidak menyimpan kredensial yang ditolak Doku atau tidak bisa dicoba', function (Closure $answer, string $field, string $message): void {
    $answer();
    $bag = 'credentials-'.$this->account->id;
    $special = PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => $this->hotel->id, 'client_id' => 'MCH-HOTEL-0001',
        'secret_key' => 'SK-hotel-rahasia', 'fee' => 0, 'due_minutes' => 30, 'is_active' => true]);

    $this->actingAs($this->admin, 'staff')
        ->put('/admin/payment-settings/'.$this->account->id.'/credentials', ['form' => $bag, 'client_id' => 'MCH-SALAH-0009', 'secret_key' => 'SK-salah-rahasia'])
        ->assertRedirect(route('admin.payment-settings.index').'#akun-'.$this->account->id)
        ->assertSessionHasErrorsIn($bag, [$field => $message])
        ->assertSessionHasInput('client_id', 'MCH-SALAH-0009')
        ->assertSessionMissing('_old_input.secret_key');

    expect($this->account->fresh())
        ->client_id->toBe('MCH-LAMA-0001')
        ->secret_key->toBe('SK-lama-rahasia')
        ->and(paymentSettingsEvents())->toBe([]);

    // Pesannya tampil di kartu akun itu, dengan client ID yang tadi diketik dan secret key kosong.
    $html = $this->actingAs($this->admin, 'staff')->from('/admin/payment-settings')->followingRedirects()
        ->put('/admin/payment-settings/'.$this->account->id.'/credentials', ['form' => $bag, 'client_id' => 'MCH-SALAH-0009', 'secret_key' => 'SK-salah-rahasia'])
        ->assertOk()
        ->getContent();
    $card = paymentCard($html, 'akun-'.$this->account->id);
    expect($card)->toContain($message)
        ->toContain('value="MCH-SALAH-0009"')
        ->not->toContain('SK-salah-rahasia')
        // Kartu akun lain tidak ikut terisi.
        ->and(paymentCard($html, 'akun-'.$special->id))->not->toContain('MCH-SALAH-0009')->not->toContain($message);
})->with([
    'secret key salah' => [fn () => dokuCredentialAnswer(400, 'invalid_signature'), 'secret_key', 'Doku menolak secret key ini untuk Client ID tersebut.'],
    'client ID tak dikenal' => [fn () => dokuCredentialAnswer(400, 'invalid_client_id'), 'client_id', 'Doku tidak mengenal Client ID ini. Periksa lagi di Back Office Doku.'],
    'galat Doku' => [fn () => dokuCredentialAnswer(500, 'internal_error'), 'credentials', 'Jawaban Doku tidak dikenali, jadi kredensial belum disimpan. Coba lagi nanti.'],
    'tidak ditemukan dengan kode lain' => [fn () => dokuCredentialAnswer(404, 'route_not_found'), 'credentials', 'Jawaban Doku tidak dikenali, jadi kredensial belum disimpan. Coba lagi nanti.'],
    'kode benar dengan status lain' => [fn () => dokuCredentialAnswer(400, 'data_not_found'), 'credentials', 'Jawaban Doku tidak dikenali, jadi kredensial belum disimpan. Coba lagi nanti.'],
    'tidak bisa dihubungi' => [fn () => Http::fake(['api-sandbox.doku.com/*' => fn () => throw new ConnectionException('Waktu habis')]), 'credentials',
        'Doku tidak bisa dihubungi, jadi kredensial belum disimpan. Coba lagi beberapa saat lagi.'],
]);

it('tidak mencoba kredensial ke API Doku produksi di luar produksi', function (): void {
    config(['payment.doku.base_url' => 'https://api.doku.com']);
    $url = '/admin/payment-settings/'.$this->account->id.'/credentials';
    $form = ['client_id' => 'MCH-BARU-0002', 'secret_key' => 'SK-baru-rahasia'];

    // Tanpa jawaban palsu, panggilan apa pun ke Doku membuat tes gagal.
    $this->actingAs($this->admin, 'staff')->put($url, $form)
        ->assertSessionHasErrorsIn('credentials-'.$this->account->id, [
            'credentials' => 'Di luar produksi, kredensial tidak dicoba ke API Doku produksi. Isi DOKU_BASE_URL dengan alamat sandbox.',
        ]);
    expect($this->account->fresh()?->secret_key)->toBe('SK-lama-rahasia');

    // Di produksi, kredensial dicoba ke API produksi. Pemeriksaan token CSRF hanya dilewati di lingkungan tes.
    $this->app['env'] = 'production';
    $this->withoutMiddleware(PreventRequestForgery::class);
    Http::fake(['api.doku.com/orders/v1/status/*' => Http::response(['error' => ['code' => 'data_not_found']], 404)]);
    $this->actingAs($this->admin, 'staff')->put($url, $form)->assertSessionHasNoErrors();

    expect($this->account->fresh()?->secret_key)->toBe('SK-baru-rahasia');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.doku.com/orders/v1/status/UJI-KREDENSIAL-'));
});

it('menolak isian kredensial yang tidak sah tanpa memanggil Doku dan tanpa menyimpan secret key di sesi', function (): void {
    $bag = 'credentials-'.$this->account->id;
    $url = '/admin/payment-settings/'.$this->account->id.'/credentials';

    foreach ([
        [['client_id' => ''], 'client_id', 'Client ID wajib diisi.'],
        [['secret_key' => ''], 'secret_key', 'Secret key wajib diisi.'],
        [['client_id' => str_repeat('A', 101)], 'client_id', 'Client ID paling banyak 100 karakter.'],
        [['secret_key' => str_repeat('s', 201)], 'secret_key', 'Secret key paling banyak 200 karakter.'],
    ] as [$overrides, $field, $message]) {
        $this->actingAs($this->admin, 'staff')->put($url, $overrides + ['form' => $bag, 'client_id' => 'MCH-BARU-0002', 'secret_key' => 'SK-baru-rahasia'])
            ->assertSessionHasErrorsIn($bag, [$field => $message])
            ->assertSessionMissing('_old_input.secret_key');
    }

    // Batasnya sendiri diterima.
    dokuCredentialAnswer();
    $this->actingAs($this->admin, 'staff')->put($url, ['client_id' => str_repeat('A', 100), 'secret_key' => str_repeat('s', 200)])->assertSessionHasNoErrors();
    expect($this->account->fresh()?->secret_key)->toBe(str_repeat('s', 200));
});

it('menampilkan formulir kredensial tanpa nilai tersimpan', function (): void {
    $this->account->update(['fee' => 4_500, 'due_minutes' => 45]);
    $html = $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')->assertOk()->getContent();

    // Akun baru memakai biaya admin dan batas bayar akun untuk semua hotel sebagai isian awal.
    expect(paymentCard($html, 'akun-baru'))->toMatch('~id="akun-baru-fee"[^>]*value="4500"~')
        ->toMatch('~id="akun-baru-due_minutes"[^>]*value="45"~');
    $card = paymentCard($html, 'akun-'.$this->account->id);

    expect($card)->toContain('Client ID dan secret key tersimpan terenkripsi dan tidak ditampilkan di sini; keduanya hanya bisa diganti.')
        ->toContain('Belum pernah diganti dari panel ini.')
        ->toContain('Di lingkungan ini kredensial dicoba ke sandbox Doku, jadi kredensial produksi akan ditolak.')
        ->toMatch('~name="client_id" type="text"[^>]*value=""~')
        ->toMatch('~name="secret_key" type="password"[^>]*autocomplete="new-password"~')
        ->not->toMatch('~name="secret_key"[^>]*value=~')
        ->and($html)->not->toContain('MCH-LAMA')->not->toContain('SK-lama');

    // Di produksi, kredensial dicoba ke API produksi, jadi catatan sandbox tidak tampil.
    $this->app['env'] = 'production';
    $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')->assertOk()->assertDontSee('dicoba ke sandbox Doku');
});

it('menambah akun khusus hotel setelah Doku menerima kredensialnya', function (): void {
    dokuCredentialAnswer();

    $response = $this->actingAs($this->admin, 'staff')->post('/admin/payment-settings', [
        'form' => 'new-account', 'hotel_id' => (string) $this->other->id, 'client_id' => 'MCH-HOTEL-0002', 'secret_key' => 'SK-hotel-rahasia',
        'fee' => 'Rp2.500', 'due_minutes' => '45',
    ]);

    $account = PaymentAccount::query()->where('hotel_id', $this->other->id)->sole();
    $response->assertRedirect(route('admin.payment-settings.index').'#akun-'.$account->id)
        ->assertSessionHas('status', 'Akun Doku ditambahkan. Kredensialnya diterima Doku.');
    expect($account)
        ->gateway->toBe(GatewayCode::Doku)
        ->client_id->toBe('MCH-HOTEL-0002')
        ->secret_key->toBe('SK-hotel-rahasia')
        ->fee->toBe(2_500)
        ->due_minutes->toBe(45)
        ->is_active->toBeTrue();
    Http::assertSent(fn (Request $request): bool => $request->header('Client-Id') === ['MCH-HOTEL-0002']);

    $terms = PaymentTerms::forHotel($this->other->id);
    expect([$terms->fee, $terms->dueMinutes])->toBe([2_500, 45]);

    $entry = Activity::query()->inLog(PaymentSettingsHistory::LOG)->sole();
    expect($entry)
        ->event->toBe('created')
        ->description->toBe('Akun Doku ditambahkan')
        ->subject_id->toBe($account->id)
        ->and($entry->getProperty('changes'))->toBe(['Biaya admin: Rp2.500', 'Batas bayar: 45 menit'])
        ->and($entry->getProperty('hotel_id'))->toBe($this->other->id)
        ->and((string) json_encode($entry->properties))->not->toContain('MCH-')->not->toContain('rahasia');

    // Hotel itu tidak lagi ditawarkan untuk akun baru, dan kartunya menyebut kapan kredensialnya diatur.
    $html = $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')->assertOk()->getContent();
    expect(paymentCard($html, 'akun-baru'))->toContain('Hotel Satu')
        ->not->toContain('Hotel Dua')
        ->not->toContain('Semua hotel')
        ->and(paymentCard($html, 'akun-'.$account->id))->toContain('Terakhir diatur '.now()->translatedFormat('j F Y, H:i').' oleh Admin Utama.');

    // Setelah semua hotel punya akun, formulir akun baru tidak tampil lagi.
    $this->actingAs($this->admin, 'staff')->post('/admin/payment-settings', ['hotel_id' => (string) $this->hotel->id, 'client_id' => 'MCH-HOTEL-0001',
        'secret_key' => 'SK-hotel-rahasia', 'fee' => '0', 'due_minutes' => '30'])->assertSessionHasNoErrors();
    $card = paymentCard($this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')->getContent(), 'akun-baru');
    expect($card)->toContain('Semua hotel sudah punya akun Doku sendiri.')
        ->not->toContain('name="client_id"');
});

it('tidak membuat akun bila Doku menolak kredensialnya', function (): void {
    dokuCredentialAnswer(400, 'invalid_signature');

    $this->actingAs($this->admin, 'staff')->post('/admin/payment-settings', [
        'form' => 'new-account', 'hotel_id' => (string) $this->other->id, 'client_id' => 'MCH-HOTEL-0002', 'secret_key' => 'SK-hotel-rahasia',
        'fee' => '2500', 'due_minutes' => '45',
    ])
        ->assertRedirect(route('admin.payment-settings.index').'#akun-baru')
        ->assertSessionHasErrorsIn('new-account', ['secret_key' => 'Doku menolak secret key ini untuk Client ID tersebut.'])
        ->assertSessionHasInput('hotel_id', (string) $this->other->id)
        ->assertSessionMissing('_old_input.secret_key');

    expect(PaymentAccount::query()->where('hotel_id', $this->other->id)->exists())->toBeFalse()
        ->and(paymentSettingsEvents())->toBe([]);

    $html = $this->actingAs($this->admin, 'staff')->from('/admin/payment-settings')->followingRedirects()->post('/admin/payment-settings', [
        'form' => 'new-account', 'hotel_id' => (string) $this->other->id, 'client_id' => 'MCH-HOTEL-0002', 'secret_key' => 'SK-hotel-rahasia',
        'fee' => '2500', 'due_minutes' => '45',
    ])->assertOk()->getContent();
    $card = paymentCard($html, 'akun-baru');
    expect($card)->toContain('Doku menolak secret key ini')
        ->toMatch('~<option value="'.$this->other->id.'" selected~')
        ->toContain('value="MCH-HOTEL-0002"')
        ->toMatch('~id="akun-baru-fee"[^>]*value="2500"~')
        ->toMatch('~id="akun-baru-due_minutes"[^>]*value="45"~');
});

it('menolak akun kedua untuk hotel yang sama atau untuk semua hotel tanpa mencoba kredensialnya', function (): void {
    PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => $this->hotel->id, 'client_id' => 'MCH-HOTEL-0001',
        'secret_key' => 'SK-hotel-rahasia', 'fee' => 0, 'due_minutes' => 30, 'is_active' => false]);
    $trashed = Hotel::factory()->create(['name' => 'Hotel Lama']);
    $trashed->delete();
    $form = ['form' => 'new-account', 'client_id' => 'MCH-BARU-0002', 'secret_key' => 'SK-baru-rahasia', 'fee' => '0', 'due_minutes' => '30'];

    foreach ([
        [(string) $this->hotel->id, 'Hotel ini sudah punya akun Doku. Ganti kredensialnya di kartu akunnya.'],
        ['', 'Akun untuk semua hotel sudah ada. Ganti kredensialnya di kartu akunnya.'],
        [(string) $trashed->id, 'Hotel yang dipilih tidak tersedia.'],
        ['99999', 'Hotel yang dipilih tidak tersedia.'],
    ] as [$hotelId, $message]) {
        $this->actingAs($this->admin, 'staff')->post('/admin/payment-settings', ['hotel_id' => $hotelId] + $form)
            ->assertSessionHasErrorsIn('new-account', ['hotel_id' => $message]);
    }

    // Biaya admin dan batas bayar diperiksa seperti di kartu akun.
    $this->actingAs($this->admin, 'staff')->post('/admin/payment-settings', ['hotel_id' => (string) $this->other->id, 'fee' => 'Rp100.001'] + $form)
        ->assertSessionHasErrorsIn('new-account', ['fee' => 'Biaya admin harus antara Rp0 dan Rp100.000.']);

    expect(PaymentAccount::query()->count())->toBe(2)
        ->and(paymentSettingsEvents())->toBe([]);
});

it('menambah akun untuk semua hotel bila belum ada', function (): void {
    $this->account->delete();
    dokuCredentialAnswer();

    $card = paymentCard($this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')->assertOk()
        ->assertSee('Belum ada akun Doku, jadi checkout memakai biaya admin Rp0 dan batas bayar 30 menit.')
        ->assertSee('semua hotel di bawah.')
        ->getContent(), 'akun-baru');
    expect($card)->toContain('<option value="" >Semua hotel</option>')
        ->toMatch('~id="akun-baru-fee"[^>]*value="0"~')
        ->toMatch('~id="akun-baru-due_minutes"[^>]*value="30"~');

    $this->actingAs($this->admin, 'staff')->post('/admin/payment-settings', ['form' => 'new-account', 'hotel_id' => '',
        'client_id' => 'MCH-GRUP-0001', 'secret_key' => 'SK-grup-rahasia', 'fee' => '0', 'due_minutes' => '30'])
        ->assertSessionHasNoErrors();

    $account = PaymentAccount::query()->sole();
    expect($account->hotel_id)->toBeNull()
        ->and(Activity::query()->inLog(PaymentSettingsHistory::LOG)->sole()->getProperty('hotel_id'))->toBeNull();
});

it('menambah akun untuk semua hotel walau setiap hotel sudah punya akun sendiri', function (): void {
    $this->account->delete();
    foreach ([$this->hotel, $this->other] as $hotel) {
        PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => $hotel->id, 'client_id' => 'MCH-HOTEL-'.$hotel->id,
            'secret_key' => 'SK-hotel-rahasia', 'fee' => 0, 'due_minutes' => 30, 'is_active' => true]);
    }
    dokuCredentialAnswer();

    $card = paymentCard($this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')->assertOk()->getContent(), 'akun-baru');
    expect($card)->toContain('<option value="" >Semua hotel</option>')
        ->not->toContain('Semua hotel sudah punya akun Doku sendiri.')
        ->not->toContain('Hotel Satu')
        ->not->toContain('Hotel Dua');

    $this->actingAs($this->admin, 'staff')->post('/admin/payment-settings', ['form' => 'new-account', 'hotel_id' => '',
        'client_id' => 'MCH-GRUP-0001', 'secret_key' => 'SK-grup-rahasia', 'fee' => '0', 'due_minutes' => '30'])
        ->assertSessionHasNoErrors();

    expect(PaymentAccount::query()->whereNull('hotel_id')->sole()->client_id)->toBe('MCH-GRUP-0001');
});

it('menonaktifkan dan mengaktifkan akun khusus hotel lalu mencatatnya', function (): void {
    $special = PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => $this->hotel->id, 'client_id' => 'MCH-HOTEL-0001',
        'secret_key' => 'SK-hotel-rahasia', 'fee' => 2_500, 'due_minutes' => 45, 'is_active' => true]);
    $url = '/admin/payment-settings/'.$special->id.'/status';

    $html = $this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')->getContent();
    expect(paymentCard($html, 'akun-'.$special->id))->toContain('Nonaktifkan akun ini')->not->toContain('Aktifkan lagi')
        ->and(paymentCard($html, 'akun-'.$this->account->id))->not->toContain('Nonaktifkan akun ini');

    $this->actingAs($this->admin, 'staff')->put($url, ['active' => '0'])
        ->assertRedirect(route('admin.payment-settings.index').'#akun-'.$special->id)
        ->assertSessionHas('status', 'Akun Doku dinonaktifkan. Hotelnya kembali memakai akun untuk semua hotel.');
    $terms = PaymentTerms::forHotel($this->hotel->id);
    expect($special->fresh()?->is_active)->toBeFalse()
        ->and([$terms->fee, $terms->dueMinutes])->toBe([0, 30]);

    // Mengulang tanpa perubahan tidak dicatat.
    $this->actingAs($this->admin, 'staff')->put($url, ['active' => '0']);
    expect(paymentCard($this->actingAs($this->admin, 'staff')->get('/admin/payment-settings')->getContent(), 'akun-'.$special->id))
        ->toContain('Aktifkan lagi')->not->toContain('Nonaktifkan akun ini');

    $this->actingAs($this->admin, 'staff')->put($url, ['active' => '1'])
        ->assertSessionHas('status', 'Akun Doku diaktifkan. Checkout hotelnya memakai akun ini lagi.');
    expect($special->fresh()?->is_active)->toBeTrue()
        ->and(PaymentTerms::forHotel($this->hotel->id)->fee)->toBe(2_500);

    $entries = Activity::query()->inLog(PaymentSettingsHistory::LOG)->orderBy('id')->get();
    expect($entries->map(fn (Activity $entry): array => [$entry->event, $entry->description, $entry->getProperty('hotel_id')])->all())->toBe([
        ['deactivated', 'Akun Doku dinonaktifkan', $this->hotel->id],
        ['activated', 'Akun Doku diaktifkan', $this->hotel->id],
    ]);

    // Akun untuk semua hotel tidak bisa dinonaktifkan.
    $this->actingAs($this->admin, 'staff')->put('/admin/payment-settings/'.$this->account->id.'/status', ['active' => '0'])->assertNotFound();
    expect($this->account->fresh()?->is_active)->toBeTrue();
});

it('tidak menonaktifkan akun hotel bila tidak ada akun aktif untuk semua hotel', function (): void {
    $this->account->update(['is_active' => false]);
    $special = PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => $this->hotel->id, 'client_id' => 'MCH-HOTEL-0001',
        'secret_key' => 'SK-hotel-rahasia', 'fee' => 0, 'due_minutes' => 30, 'is_active' => true]);
    $message = 'Akun ini tidak bisa dinonaktifkan, karena belum ada akun aktif untuk semua hotel. Tanpa akun itu, hotelnya tidak bisa menerima pembayaran.';

    $this->actingAs($this->admin, 'staff')->put('/admin/payment-settings/'.$special->id.'/status', ['active' => '0'])
        ->assertRedirect(route('admin.payment-settings.index').'#akun-'.$special->id)
        ->assertSessionHasErrorsIn('status-'.$special->id, ['active' => $message]);

    expect($special->fresh()?->is_active)->toBeTrue()
        ->and(paymentSettingsEvents())->toBe([]);
    $html = $this->actingAs($this->admin, 'staff')->from('/admin/payment-settings')->followingRedirects()
        ->put('/admin/payment-settings/'.$special->id.'/status', ['active' => '0'])
        ->assertOk()
        ->getContent();
    expect(paymentCard($html, 'akun-'.$special->id))->toContain($message);
});

it('tidak menyimpan perubahan akun yang jejaknya gagal ditulis', function (): void {
    dokuCredentialAnswer();
    $special = PaymentAccount::query()->create(['gateway' => GatewayCode::Doku, 'hotel_id' => $this->hotel->id, 'client_id' => 'MCH-HOTEL-0001',
        'secret_key' => 'SK-hotel-rahasia', 'fee' => 2_500, 'due_minutes' => 45, 'is_active' => true]);
    Activity::creating(fn () => throw new RuntimeException('Jejak gagal ditulis'));
    $this->withoutExceptionHandling()->actingAs($this->admin, 'staff');

    expect(fn () => $this->post('/admin/payment-settings', ['hotel_id' => (string) $this->other->id, 'client_id' => 'MCH-HOTEL-0002',
        'secret_key' => 'SK-hotel-rahasia', 'fee' => '0', 'due_minutes' => '30']))->toThrow(RuntimeException::class, 'Jejak gagal ditulis')
        ->and(fn () => $this->put('/admin/payment-settings/'.$this->account->id.'/credentials', ['client_id' => 'MCH-BARU-0002',
            'secret_key' => 'SK-baru-rahasia']))->toThrow(RuntimeException::class, 'Jejak gagal ditulis')
        ->and(fn () => $this->put('/admin/payment-settings/'.$special->id.'/status', ['active' => '0']))->toThrow(RuntimeException::class, 'Jejak gagal ditulis')
        ->and(fn () => $this->put('/admin/payment-settings/'.$special->id, ['fee' => '3000', 'due_minutes' => '60']))->toThrow(RuntimeException::class, 'Jejak gagal ditulis');

    expect(PaymentAccount::query()->where('hotel_id', $this->other->id)->exists())->toBeFalse()
        ->and($this->account->fresh())
        ->client_id->toBe('MCH-LAMA-0001')
        ->secret_key->toBe('SK-lama-rahasia')
        ->and($special->fresh())
        ->is_active->toBeTrue()
        ->fee->toBe(2_500);
});

it('membatasi percobaan kredensial per menit', function (): void {
    dokuCredentialAnswer(400, 'invalid_signature');
    $url = '/admin/payment-settings/'.$this->account->id.'/credentials';

    foreach (range(1, 10) as $attempt) {
        $this->actingAs($this->admin, 'staff')->put($url, ['client_id' => 'MCH-SALAH-0009', 'secret_key' => 'SK-salah-'.$attempt])->assertRedirect();
    }

    $this->actingAs($this->admin, 'staff')->put($url, ['client_id' => 'MCH-SALAH-0009', 'secret_key' => 'SK-salah-11'])->assertTooManyRequests();
    $this->actingAs($this->admin, 'staff')->post('/admin/payment-settings', ['hotel_id' => (string) $this->other->id])->assertTooManyRequests();
    Http::assertSentCount(10);
});
