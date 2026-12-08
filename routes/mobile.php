<?php

declare(strict_types=1);

use App\Http\Api\Mobile\Controllers\AccountDeletionController;
use App\Http\Api\Mobile\Controllers\AuthController;
use App\Http\Api\Mobile\Controllers\AvailabilityController;
use App\Http\Api\Mobile\Controllers\BookingController;
use App\Http\Api\Mobile\Controllers\CatalogController;
use App\Http\Api\Mobile\Controllers\ConfigController;
use App\Http\Api\Mobile\Controllers\CountryController;
use App\Http\Api\Mobile\Controllers\EmailVerificationController;
use App\Http\Api\Mobile\Controllers\HealthController;
use App\Http\Api\Mobile\Controllers\HotelController;
use App\Http\Api\Mobile\Controllers\MyBookingController;
use App\Http\Api\Mobile\Controllers\PasswordController;
use App\Http\Api\Mobile\Controllers\ProfileController;
use App\Http\Api\Mobile\Controllers\RegisterController;
use App\Http\Api\Mobile\Controllers\ReviewController;
use App\Http\Api\Mobile\Controllers\RoomController;
use App\Http\Api\Mobile\Middleware\Idempotent;
use App\Http\Api\Mobile\Middleware\PreventCaching;
use Illuminate\Support\Facades\Route;

/*
| API aplikasi mobile. Berkas ini dimuat dengan prefix /api/mobile/v1, awalan nama "mobile.", dan grup middleware "mobile"
| (bootstrap/app.php). Daftar endpoint dan tahapannya: docs/mobile/RENCANA-PENGEMBANGAN.md §4.1.5; rincian field:
| docs/mobile/KONTRAK-API.md. Alamat yang tidak ada dan metode yang salah dijawab galat JSON (ApiExceptions).
*/

// ID di alamat: bilangan bulat positif sampai sembilan digit. Selain itu alamatnya tidak dikenal (404).
$id = '[1-9][0-9]{0,8}';
// Kode booking di alamat: huruf, angka, dan tanda hubung, misalnya DM-7K3QXM.
$code = '[A-Za-z0-9-]{1,40}';

Route::get('health', HealthController::class)->name('health');
Route::get('config', ConfigController::class)->name('config');

// Inkremen 1: katalog, tanpa token.
Route::get('hotels', [HotelController::class, 'index'])->name('hotels.index');
Route::get('hotels/{hotel}', [HotelController::class, 'show'])->where('hotel', $id)->name('hotels.show');
Route::get('hotels/{hotel}/gallery', [HotelController::class, 'gallery'])->where('hotel', $id)->name('hotels.gallery');
Route::get('hotels/{hotel}/reviews', [HotelController::class, 'reviews'])->where('hotel', $id)->name('hotels.reviews');
Route::get('hotels/{hotel}/extrabed', [HotelController::class, 'extrabed'])->where('hotel', $id)->name('hotels.extrabed');
Route::get('rooms', [RoomController::class, 'index'])->name('rooms.index');
Route::get('rooms/{room}', [RoomController::class, 'show'])->where('room', $id)->name('rooms.show');
Route::get('availability', AvailabilityController::class)->name('availability');
Route::get('packages', [CatalogController::class, 'packages'])->name('packages.index');
Route::get('packages/{package}', [CatalogController::class, 'package'])->where('package', $id)->name('packages.show');
Route::get('promos', [CatalogController::class, 'promos'])->name('promos.index');
Route::get('promos/{promo}', [CatalogController::class, 'promo'])->where('promo', $id)->name('promos.show');
Route::get('events', [CatalogController::class, 'events'])->name('events.index');
Route::get('events/{event}', [CatalogController::class, 'event'])->where('event', $id)->name('events.show');

// Inkremen 2: akun (KONTRAK-API.md §4). Jawaban akun tidak boleh disimpan cache, dan endpoint yang memeriksa password atau
// kode, serta yang mengirim kode ke email, punya batas permintaan sendiri (§4.5).
Route::get('countries', CountryController::class)->name('countries');

Route::middleware(PreventCaching::class)->group(function () use ($code): void {
    Route::middleware('throttle:mobile-auth')->group(function (): void {
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
        Route::post('auth/google', [AuthController::class, 'google'])->name('auth.google');
        Route::post('auth/register/verify', [RegisterController::class, 'verify'])->name('auth.register.verify');
        Route::post('auth/reset-password', [PasswordController::class, 'reset'])->name('auth.reset-password');
    });

    Route::middleware('throttle:mobile-code')->group(function (): void {
        Route::post('auth/register', [RegisterController::class, 'store'])->name('auth.register');
        Route::post('auth/register/resend', [RegisterController::class, 'resend'])->name('auth.register.resend');
        Route::post('auth/forgot-password', [PasswordController::class, 'forgot'])->name('auth.forgot-password');
    });

    Route::middleware('auth:mobile')->group(function () use ($code): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('me', [ProfileController::class, 'show'])->name('me.show');
        Route::patch('me', [ProfileController::class, 'update'])->name('me.update');
        Route::get('me/loyalty', [ProfileController::class, 'loyalty'])->name('me.loyalty');
        Route::put('me/password', [PasswordController::class, 'update'])->middleware('throttle:mobile-auth')->name('me.password');
        Route::post('me/email/verification', [EmailVerificationController::class, 'send'])->middleware('throttle:mobile-code')->name('me.email.verification');
        Route::post('me/email/verify', [EmailVerificationController::class, 'verify'])->middleware('throttle:mobile-auth')->name('me.email.verify');

        // Inkremen 3: pemesanan dan pembayaran (KONTRAK-API.md §5). Membuat booking memakai Idempotency-Key dan batas
        // permintaannya sendiri, begitu pula cek status bayar yang bisa bertanya ke Doku (§5.6).
        Route::post('bookings/quote', [BookingController::class, 'quote'])->name('bookings.quote');
        Route::post('bookings', [BookingController::class, 'store'])->middleware(['throttle:mobile-booking', Idempotent::class])->name('bookings.store');
        Route::get('me/bookings', [MyBookingController::class, 'index'])->name('me.bookings.index');
        Route::get('me/bookings/{code}', [MyBookingController::class, 'show'])->where('code', $code)->name('me.bookings.show');
        Route::get('me/bookings/{code}/payment-status', [MyBookingController::class, 'paymentStatus'])->where('code', $code)
            ->middleware('throttle:mobile-payment-status')->name('me.bookings.payment-status');
        Route::get('me/bookings/{code}/invoice', [MyBookingController::class, 'invoice'])->where('code', $code)->name('me.bookings.invoice');

        // Inkremen 4: ulasan dari riwayat booking (KONTRAK-API.md §6, keputusan M-12), dimoderasi staf seperti ulasan situs.
        Route::post('me/bookings/{code}/review', [ReviewController::class, 'store'])->where('code', $code)->name('me.bookings.review');

        // Inkremen 5: hapus akun (KONTRAK-API.md §7, keputusan M-11), dengan password atau kode email.
        Route::post('me/deletion-code', [AccountDeletionController::class, 'sendCode'])->middleware('throttle:mobile-code')->name('me.deletion-code');
        Route::delete('me', [AccountDeletionController::class, 'destroy'])->middleware('throttle:mobile-auth')->name('me.destroy');
    });
});
