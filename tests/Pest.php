<?php

declare(strict_types=1);

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSource;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\BedType;
use App\Domain\Catalog\GalleryCategory;
use App\Domain\Catalog\GalleryItem;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Inventory\CalendarNight;
use App\Domain\Inventory\RoomRate;
use App\Domain\Member\Member;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Domain\Payment\Doku\DokuSignature;
use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Promotion\BookingDiscountType;
use App\Domain\Promotion\LoyaltyTier;
use App\Domain\Promotion\PromoCode;
use App\Domain\Promotion\PromoDiscountType;
use App\Http\Api\Mobile\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Database\Seeders\LoyaltyTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Uji konkurensi memakai proses sungguhan, jadi datanya harus di-commit: tanpa RefreshDatabase.
pest()->extend(TestCase::class)->in('Concurrency');

/**
 * Membuat kamar untuk sebuah hotel; atribut tambahan menimpa bawaannya.
 *
 * @param  array<string, mixed>  $attributes
 */
function roomFor(Hotel $hotel, array $attributes = []): Room
{
    $type = RoomType::query()->firstOrCreate(['hotel_id' => $hotel->id, 'name' => 'Deluxe']);

    return Room::query()->create($attributes + [
        'hotel_id' => $hotel->id,
        'room_type_id' => $type->id,
        'name' => 'Deluxe Double',
        'capacity' => 2,
        'bed_type' => BedType::Double,
        'includes_breakfast' => true,
        'has_wifi' => true,
        'base_price' => 400_000,
        'total_units' => 5,
        'sort_order' => 1,
    ]);
}

/**
 * Membuat tipe kamar untuk sebuah hotel.
 */
function roomTypeFor(Hotel $hotel, string $name, int $sortOrder = 0): RoomType
{
    return RoomType::query()->create(['hotel_id' => $hotel->id, 'name' => $name, 'sort_order' => $sortOrder]);
}

/**
 * Harga dan jatah kamar untuk malam-malam berurutan mulai tanggal tertentu.
 *
 * @param  list<int>  $prices
 */
function ratesFrom(Room $room, CarbonImmutable $from, array $prices, int $allotment = 5): void
{
    foreach ($prices as $offset => $price) {
        RoomRate::query()->create(['room_id' => $room->id, 'date' => $from->addDays($offset)->toDateString(), 'price' => $price, 'allotment' => $allotment]);
    }
}

/**
 * Booking yang memegang kamar untuk tanggal-tanggal tertentu, dengan extrabed bila diminta.
 *
 * @param  list<string>  $dates
 */
function bookNights(Room $room, array $dates, int $quantity, BookingStatus $status, int $extrabeds = 0, ?Member $member = null): Booking
{
    $booking = Booking::query()->create([
        'code' => 'UJI-'.fake()->unique()->numerify('######'),
        'hotel_id' => $room->hotel_id,
        'member_id' => ($member ?? Member::factory()->create())->id,
        'source' => BookingSource::Web,
        'status' => $status,
        'check_in_date' => $dates[0],
        'check_out_date' => CarbonImmutable::parse($dates[array_key_last($dates)])->addDay()->toDateString(),
        'guest_count' => 2,
        'guest_name' => 'Tamu Uji',
        'room_subtotal' => 0,
        'extrabed_quantity' => $extrabeds,
        'total' => 0,
    ]);
    $line = $booking->rooms()->create(['room_id' => $room->id, 'room_name' => $room->name, 'bed_type' => $room->bed_type->value, 'quantity' => $quantity, 'subtotal' => 0]);

    foreach ($dates as $date) {
        $booking->nights()->create(['booking_room_id' => $line->id, 'room_id' => $room->id, 'date' => $date, 'quantity' => $quantity, 'unit_price' => 0]);
    }

    return $booking;
}

/**
 * Riwayat menginap lunas yang tanggal check-out-nya sudah lewat, untuk diskon tamu berulang.
 */
function pastPaidStays(Member $member, Room $room, int $count): void
{
    foreach (range(1, $count) as $number) {
        bookNights($room, [today()->subDays(30 * $number)->toDateString()], 1, BookingStatus::Paid, member: $member);
    }
}

/**
 * Kode promo yang sedang berlaku; atribut tambahan menimpa bawaannya (potongan Rp50.000, semua hotel).
 *
 * @param  array<string, mixed>  $attributes
 */
function promoCode(array $attributes = []): PromoCode
{
    return PromoCode::query()->create($attributes + [
        'code' => 'HEMAT50',
        'discount_type' => PromoDiscountType::Fixed,
        'discount_value' => 50_000,
        'starts_on' => today()->subMonth()->toDateString(),
        'ends_on' => today()->addMonths(2)->toDateString(),
        'per_member_limit' => 1,
        'is_active' => true,
    ]);
}

/**
 * Menandai sebuah booking memakai kode promo, seperti yang ditulis PlaceBooking.
 */
function usePromo(Booking $booking, PromoCode $promo, int $amount = 50_000): void
{
    $booking->discounts()->create(['type' => BookingDiscountType::PromoCode, 'promo_code_id' => $promo->id, 'label' => 'Kode '.$promo->code, 'amount' => $amount]);
}

/**
 * Ringkasan malam di kalender: [harga, jatah, terjual, sisa, keadaan, lewat] per tanggal.
 *
 * @param  list<CalendarNight>  $nights
 * @return array<string, array{?int, ?int, int, int, string, bool}>
 */
function calendarNights(array $nights): array
{
    $summary = [];
    foreach ($nights as $night) {
        $summary[$night->date->toDateString()] = [$night->price, $night->allotment, $night->sold, $night->left(), $night->state()->value, $night->past];
    }

    return $summary;
}

/**
 * Membuat kategori galeri; tanpa induk berarti kategori utama.
 */
function galleryCategory(Hotel $hotel, string $name, int $order, ?GalleryCategory $parent = null): GalleryCategory
{
    return GalleryCategory::query()->create(['hotel_id' => $hotel->id, 'parent_id' => $parent?->id, 'name' => $name, 'sort_order' => $order]);
}

/**
 * Membuat foto galeri, bila perlu beserta gambar palsu yang namanya diambil dari judul.
 */
function galleryPhoto(GalleryCategory $category, string $title, int $order, bool $image = true): GalleryItem
{
    $photo = GalleryItem::query()->create(['hotel_id' => $category->hotel_id, 'gallery_category_id' => $category->id, 'title' => $title, 'sort_order' => $order]);
    if ($image) {
        $photo->addMedia(UploadedFile::fake()->image(Str::slug($title).'.jpg', 40, 30))->toMediaCollection('image');
    }

    return $photo;
}

/**
 * Member dengan satu booking di hotel kamar itu, sepuluh hari lagi; atribut tambahan menimpa bawaan factory.
 *
 * @param  array<string, mixed>  $attributes
 */
function guestMember(Room $room, array $attributes = [], BookingStatus $status = BookingStatus::Paid): Member
{
    $member = Member::factory()->create($attributes);
    bookNights($room, [CarbonImmutable::today()->addDays(10)->toDateString()], 1, $status, member: $member);

    return $member;
}

/**
 * Tingkat diskon tamu berulang dengan angka sementara dari LoyaltyTierSeeder (5% setelah 3 kali menginap), dinyalakan
 * seperti oleh super admin. Di luar lokal seeder itu membuatnya nonaktif (MATRIKS-FITUR.md A.7).
 */
function provisionalLoyaltyTier(): LoyaltyTier
{
    app(LoyaltyTierSeeder::class)->run();
    $tier = LoyaltyTier::query()->sole();
    $tier->update(['is_active' => true]);

    return $tier;
}

/**
 * Ulasan tamu atas booking lunas yang sudah check-out sepuluh hari lalu di hotel kamar itu.
 *
 * @param  array<string, mixed>  $attributes
 */
function reviewFor(Room $room, int $rating, ReviewStatus $status = ReviewStatus::Pending, array $attributes = [], ?Member $member = null): Review
{
    $member ??= Member::factory()->create();
    $booking = bookNights($room, [CarbonImmutable::today()->subDays(11)->toDateString()], 1, BookingStatus::Paid, member: $member);

    return Review::query()->create($attributes + [
        'booking_id' => $booking->id,
        'member_id' => $member->id,
        'hotel_id' => $room->hotel_id,
        'rating' => $rating,
        'status' => $status,
    ]);
}

// Doku

/** Kredensial sandbox tiruan untuk tes; bukan kredensial Doku sungguhan. */
const DOKU_TEST_CLIENT_ID = 'BRN-0001-1700000000001';

const DOKU_TEST_SECRET = 'SK-uji-bukan-rahasia-123';

/**
 * Doku sebagai penyedia pembayaran, dengan kredensial sandbox tiruan. Setiap panggilan ke Doku harus dipalsukan.
 */
function useDokuSandbox(): void
{
    config([
        'payment.gateway' => 'doku',
        'payment.doku.base_url' => 'https://api-sandbox.doku.com',
        'payment.doku.client_id' => DOKU_TEST_CLIENT_ID,
        'payment.doku.secret_key' => DOKU_TEST_SECRET,
    ]);
}

/**
 * Tagihan Doku yang menunggu pembayaran untuk booking satu malam.
 */
function pendingDokuPayment(Room $room, int $amount = 300_000, ?CarbonImmutable $expiresAt = null, ?CarbonImmutable $createdAt = null, ?Member $member = null): Payment
{
    $expiresAt ??= CarbonImmutable::now()->addMinutes(20);
    $booking = bookNights($room, [CarbonImmutable::today()->addDays(10)->toDateString()], 1, BookingStatus::Pending, member: $member);
    $booking->forceFill(['total' => $amount, 'expires_at' => $expiresAt])->save();

    $payment = new Payment([
        'gateway' => GatewayCode::Doku,
        'invoice_number' => $booking->code,
        'amount' => $amount,
        'status' => PaymentStatus::Pending,
        'expires_at' => $expiresAt,
    ]);
    $payment->booking()->associate($booking);
    $payment->created_at = $createdAt ?? CarbonImmutable::now()->subMinutes(10);
    $payment->save();

    return $payment;
}

/**
 * Jawaban cek status Doku (GET /orders/v1/status/{invoice}), dengan data tamu seperti jawaban sungguhan.
 *
 * @return array<string, mixed>
 */
function dokuStatusBody(string $invoice, int|string $amount, string $status = 'SUCCESS'): array
{
    return [
        'order' => ['invoice_number' => $invoice, 'amount' => $amount],
        'transaction' => ['status' => $status, 'date' => '2026-11-26T03:00:00Z', 'original_request_id' => 'a1b2c3'],
        'service' => ['id' => 'VIRTUAL_ACCOUNT'],
        'acquirer' => ['id' => 'BCA'],
        'channel' => ['id' => 'VIRTUAL_ACCOUNT_BCA'],
        'virtual_account_info' => ['virtual_account_number' => '1900800000000001'],
        'customer' => ['name' => 'Siti Aminah', 'email' => 'siti@example.test'],
    ];
}

/**
 * Mengirim notifikasi Doku dengan isi apa adanya, bertanda tangan kecuali header-nya diberikan.
 *
 * @param  array<string, string>|null  $headers
 */
function postDokuNotification(string $body, ?array $headers = null, string $url = 'http://localhost/payments/doku/notification'): TestResponse
{
    if ($headers === null) {
        $requestId = (string) Str::uuid();
        $timestamp = now('UTC')->format('Y-m-d\TH:i:s\Z');
        $headers = [
            'Client-Id' => DOKU_TEST_CLIENT_ID,
            'Request-Id' => $requestId,
            'Request-Timestamp' => $timestamp,
            'Signature' => DokuSignature::make(DOKU_TEST_CLIENT_ID, $requestId, $timestamp, '/payments/doku/notification', $body, DOKU_TEST_SECRET),
        ];
    }

    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call('POST', $url, [], [], [], $server, $body);
}

// API mobile

/**
 * Route khusus tes di bawah API mobile, dengan grup middleware yang sama, untuk memeriksa format galat dan guard token
 * sebelum ada endpoint yang memakainya: validasi masa menginap, member dari token Bearer, dan galat server.
 */
function mobileTestRoutes(): void
{
    Route::middleware('mobile')->prefix('api/mobile/v1/__test')->group(function (): void {
        Route::get('stay', static function (Request $request): JsonResponse {
            $request->validate(
                ['check_in' => ['required', 'date_format:Y-m-d'], 'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in']],
                ['check_out.after' => 'Check-out harus setelah check-in.'],
            );

            return ApiResponse::ok(null);
        });
        Route::get('me', static fn (Request $request): JsonResponse => ApiResponse::ok(['id' => $request->user('mobile')?->getAuthIdentifier()]))
            ->middleware('auth:mobile');
        Route::get('boom', static fn () => throw new RuntimeException('Rincian internal yang tidak boleh terkirim.'));
    });
}

/**
 * Jawaban API mobile harus sama persis dengan contoh kontrak tests/Fixtures/api/mobile/v1/{name}.json, sampai tipe nilainya
 * ({} lawan [], 5.0 lawan 5). Contoh yang sama didekode tes aplikasi Flutter. Setelah perubahan kontrak yang disengaja,
 * buat ulang contohnya dengan UPDATE_CONTRACT=1 php artisan test --filter=ContractTest.
 */
function assertMobileContract(TestResponse $response, string $name): void
{
    $file = base_path('tests/Fixtures/api/mobile/v1/'.$name.'.json');
    $decoded = json_decode((string) $response->getContent(), flags: JSON_THROW_ON_ERROR);

    // Teks token memuat id baris token, yang berganti di setiap run (auto-increment MariaDB tidak mundur saat rollback).
    if (isset($decoded->data->token) && is_string($decoded->data->token)) {
        expect($decoded->data->token)->toMatch('/^\d+\|[A-Za-z0-9]{40,}$/');
        $decoded->data->token = '<token>';
    }

    // Tanda tangan alamat invoice dibuat dengan APP_KEY, yang berbeda di setiap lingkungan (CI membuat kunci baru).
    if (isset($decoded->data->invoice_url) && is_string($decoded->data->invoice_url)) {
        expect($decoded->data->invoice_url)->toMatch('/&signature=[0-9a-f]{64}$/');
        $decoded->data->invoice_url = (string) preg_replace('/&signature=[0-9a-f]{64}$/', '&signature=<signature>', $decoded->data->invoice_url);
    }
    $actual = json_encode($decoded, JSON_PRETTY_PRINT | ApiResponse::JSON_FLAGS | JSON_THROW_ON_ERROR)."\n";

    if (getenv('UPDATE_CONTRACT') === '1') {
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $actual);
    }

    expect(File::exists($file))->toBeTrue("Contoh kontrak {$name}.json belum ada; buat dengan UPDATE_CONTRACT=1.")
        ->and($actual)->toBe(File::get($file));
}
