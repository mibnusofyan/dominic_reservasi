<?php

declare(strict_types=1);

use App\Http\Controllers\BookingController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\FakePaymentController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Member\ForgotPasswordController;
use App\Http\Controllers\Member\GoogleLoginController;
use App\Http\Controllers\Member\LoginController;
use App\Http\Controllers\Member\ProfileController;
use App\Http\Controllers\Member\RegisterController;
use App\Http\Controllers\Member\ResetPasswordController;
use App\Http\Controllers\Member\UnsubscribeController;
use App\Http\Controllers\Member\VerifyEmailController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\RequireHotel;
use App\Support\UrlKey;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('lang/{locale}', LocaleController::class)->name('locale.switch');
Route::get('privacy-policy', PrivacyPolicyController::class)->name('privacy');
Route::get('robots.txt', RobotsController::class)->name('robots');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

// Pencarian kamar di semua hotel, di semua host.
Route::get('search', SearchController::class)->name('search');

// Akun member, di semua host: situs grup dan semua situs hotel.
Route::middleware('guest:member')->group(function (): void {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');

    Route::get('forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [ResetPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('register.store');
    Route::get('register/check-email', [RegisterController::class, 'sent'])->name('register.sent');

    // Alamat yang sama dengan sistem lama, supaya redirect URI di Google Cloud Console tetap berlaku.
    Route::get('google/auth', [GoogleLoginController::class, 'redirect'])->name('google.redirect');
    Route::get('google/callback', [GoogleLoginController::class, 'callback'])
        ->middleware('throttle:10,1')
        ->name('google.callback');
});

Route::post('logout', [LoginController::class, 'destroy'])->middleware('auth:member')->name('logout');

// Verifikasi email: tautannya bisa dibuka tanpa masuk; pengiriman ulang untuk member yang sedang masuk.
Route::get('email/verify/{id}/{hash}', [VerifyEmailController::class, 'verify'])
    ->middleware('throttle:6,1')
    ->name('verification.verify');
Route::post('email/verification-notification', [VerifyEmailController::class, 'resend'])
    ->middleware(['auth:member', 'throttle:6,1'])
    ->name('verification.send');

// Profil member yang sedang masuk. Tidak ada ID member di alamat, jadi tidak bisa dipakai untuk member lain.
Route::middleware('auth:member')->group(function (): void {
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    // Riwayat booking di semua hotel; setiap booking ditautkan ke situs hotelnya.
    Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1')
        ->name('profile.password');
    Route::post('profile/email', [ProfileController::class, 'requestEmailChange'])
        ->middleware('throttle:6,1')
        ->name('profile.email');
});
Route::get('profile/email/confirm/{member}', [ProfileController::class, 'confirmEmailChange'])
    ->middleware('throttle:6,1')
    ->name('profile.email.confirm');

// Berhenti menerima email promosi lewat tautan bertanda tangan.
Route::get('unsubscribe', [UnsubscribeController::class, 'info'])->name('unsubscribe.info');
Route::get('unsubscribe/{member}', [UnsubscribeController::class, 'show'])->name('unsubscribe.show');
Route::post('unsubscribe/{member}', [UnsubscribeController::class, 'store'])->name('unsubscribe.store');

// Halaman situs hotel. Di host situs grup, semuanya dijawab 404.
Route::middleware(RequireHotel::class)->group(function (): void {
    Route::get('rooms', [RoomController::class, 'index'])->name('rooms.index');
    Route::get('rooms/{room}', [RoomController::class, 'show'])->where('room', UrlKey::PATTERN)->name('rooms.show');

    Route::get('facilities', FacilityController::class)->name('facilities.index');
    Route::get('gallery/{category}', GalleryController::class)->where('category', UrlKey::PATTERN)->name('gallery.show');

    Route::get('packages', [OfferController::class, 'packages'])->name('packages.index');
    Route::get('promos', [OfferController::class, 'promos'])->name('promos.index');

    Route::get('events', [EventController::class, 'index'])->name('events.index');
    Route::get('events/{event}', [EventController::class, 'show'])->where('event', UrlKey::PATTERN)->name('events.show');

    // Checkout dan status booking: hanya untuk member yang sedang masuk, dan hanya booking miliknya (C-04, C-13).
    Route::middleware('auth:member')->group(function (): void {
        Route::get('checkout', [CheckoutController::class, 'create'])->name('checkout.create');
        Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:6,1')->name('checkout.store');
        Route::get('bookings/{code}', [BookingController::class, 'show'])->name('bookings.show');

        // Halaman bayar tiruan; hanya ada bila config/payment.php memakai pembayaran tiruan, dan tidak di produksi.
        Route::get('payments/fake/{invoice}', [FakePaymentController::class, 'show'])->name('payments.fake.show');
        Route::post('payments/fake/{invoice}', [FakePaymentController::class, 'store'])->name('payments.fake.store');
    });

    // Invoice PDF lewat alamat bertanda tangan, bisa dibuka dari email tanpa masuk. Tanda tangannya atas path saja.
    Route::get('invoices/{code}', InvoiceController::class)->middleware('signed:relative')->name('invoices.show');

    // Formulir ulasan lewat alamat bertanda tangan dari email undangan, bisa diisi tanpa masuk. Formulir dan kirimannya
    // memakai tanda tangan yang sama, karena path-nya sama.
    Route::get('reviews/{code}', [ReviewController::class, 'create'])->middleware('signed:relative')->name('reviews.create');
    Route::post('reviews/{code}', [ReviewController::class, 'store'])
        ->middleware(['signed:relative', 'throttle:6,1'])
        ->name('reviews.store');
});
