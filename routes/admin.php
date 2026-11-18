<?php

declare(strict_types=1);

use App\Http\Admin\Controllers\ActiveHotelController;
use App\Http\Admin\Controllers\BookingController;
use App\Http\Admin\Controllers\DashboardController;
use App\Http\Admin\Controllers\ForgotPasswordController;
use App\Http\Admin\Controllers\HomeContentController;
use App\Http\Admin\Controllers\LoginController;
use App\Http\Admin\Controllers\RateController;
use App\Http\Admin\Controllers\ResetPasswordController;
use App\Http\Admin\Controllers\RoomController;
use App\Http\Admin\Controllers\RoomImageController;
use App\Http\Admin\Controllers\RoomTypeController;
use App\Http\Admin\Controllers\SliderController;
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

    // Kamar, tipe kamar, serta harga dan jatah per malam (matriks fitur E-11 sampai E-14), untuk staf yang punya hak kamar.
    Route::middleware('can:rooms.manage')->group(function (): void {
        Route::get('rooms', [RoomController::class, 'index'])->name('rooms.index');
        Route::get('rooms/create', [RoomController::class, 'create'])->name('rooms.create');
        Route::post('rooms', [RoomController::class, 'store'])->name('rooms.store');
        Route::get('rooms/{room}/edit', [RoomController::class, 'edit'])->whereNumber('room')->name('rooms.edit');
        Route::put('rooms/{room}', [RoomController::class, 'update'])->whereNumber('room')->name('rooms.update');
        Route::post('rooms/{room}/move', [RoomController::class, 'move'])->whereNumber('room')->name('rooms.move');
        Route::delete('rooms/{room}', [RoomController::class, 'destroy'])->whereNumber('room')->name('rooms.destroy');
        Route::post('rooms/{room}/images', [RoomImageController::class, 'store'])->whereNumber('room')->name('rooms.images.store');
        Route::post('rooms/{room}/images/{image}/move', [RoomImageController::class, 'move'])->whereNumber(['room', 'image'])->name('rooms.images.move');
        Route::delete('rooms/{room}/images/{image}', [RoomImageController::class, 'destroy'])->whereNumber(['room', 'image'])->name('rooms.images.destroy');

        Route::get('room-types', [RoomTypeController::class, 'index'])->name('room-types.index');
        Route::post('room-types', [RoomTypeController::class, 'store'])->name('room-types.store');
        Route::put('room-types/{roomType}', [RoomTypeController::class, 'update'])->whereNumber('roomType')->name('room-types.update');
        Route::post('room-types/{roomType}/move', [RoomTypeController::class, 'move'])->whereNumber('roomType')->name('room-types.move');
        Route::delete('room-types/{roomType}', [RoomTypeController::class, 'destroy'])->whereNumber('roomType')->name('room-types.destroy');

        Route::get('rates', [RateController::class, 'index'])->name('rates.index');
        Route::post('rates', [RateController::class, 'update'])->name('rates.update');
        Route::post('rates/bulk', [RateController::class, 'bulk'])->name('rates.bulk');
    });

    // Konten beranda situs hotel: slider, overview, dan judul bagian (matriks fitur E-15), untuk staf yang punya hak
    // hotel; di sistem lama ketiganya dilindungi hak "akses hotel".
    Route::middleware('can:hotels.manage')->group(function (): void {
        Route::get('home-content', [HomeContentController::class, 'edit'])->name('home-content.edit');
        Route::put('home-content', [HomeContentController::class, 'update'])->name('home-content.update');
        Route::post('home-content/images', [HomeContentController::class, 'storeImage'])->name('home-content.images.store');
        Route::post('home-content/images/{image}/move', [HomeContentController::class, 'moveImage'])->whereNumber('image')->name('home-content.images.move');
        Route::delete('home-content/images/{image}', [HomeContentController::class, 'destroyImage'])->whereNumber('image')->name('home-content.images.destroy');

        Route::get('sliders/create', [SliderController::class, 'create'])->name('sliders.create');
        Route::post('sliders', [SliderController::class, 'store'])->name('sliders.store');
        Route::get('sliders/{slider}/edit', [SliderController::class, 'edit'])->whereNumber('slider')->name('sliders.edit');
        Route::put('sliders/{slider}', [SliderController::class, 'update'])->whereNumber('slider')->name('sliders.update');
        Route::post('sliders/{slider}/move', [SliderController::class, 'move'])->whereNumber('slider')->name('sliders.move');
        Route::delete('sliders/{slider}', [SliderController::class, 'destroy'])->whereNumber('slider')->name('sliders.destroy');
    });
});
