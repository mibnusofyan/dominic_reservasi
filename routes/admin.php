<?php

declare(strict_types=1);

use App\Http\Admin\Controllers\ActiveHotelController;
use App\Http\Admin\Controllers\BookingController;
use App\Http\Admin\Controllers\DashboardController;
use App\Http\Admin\Controllers\ForgotPasswordController;
use App\Http\Admin\Controllers\LoginController;
use App\Http\Admin\Controllers\RateController;
use App\Http\Admin\Controllers\ResetPasswordController;
use App\Http\Admin\Middleware\ShareAdminContext;
use Illuminate\Support\Facades\Route;

/*
| Panel admin. Berkas ini dimuat dengan prefix /admin dan awalan nama "admin." (bootstrap/app.php).
*/

Route::middleware('guest:staff')->group(function (): void {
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
});

Route::middleware(['auth:staff', ShareAdminContext::class])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::put('active-hotel', [ActiveHotelController::class, 'update'])->name('active-hotel.update');
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    // Booking hotel aktif (matriks fitur E-05, E-06, E-27, E-28), untuk staf yang punya hak booking.
    Route::middleware('can:bookings.manage')->group(function (): void {
        Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
        // Didaftarkan sebelum bookings/{code}, supaya "export" tidak dibaca sebagai kode booking.
        Route::get('bookings/export', [BookingController::class, 'export'])->name('bookings.export');
        Route::get('bookings/{code}', [BookingController::class, 'show'])->name('bookings.show');
        Route::post('bookings/{code}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    });

    // Harga dan jatah kamar per malam (matriks fitur E-13), untuk staf yang punya hak kamar.
    Route::middleware('can:rooms.manage')->group(function (): void {
        Route::get('rates', [RateController::class, 'index'])->name('rates.index');
        Route::post('rates', [RateController::class, 'update'])->name('rates.update');
        Route::post('rates/bulk', [RateController::class, 'bulk'])->name('rates.bulk');
    });
});
