<?php

declare(strict_types=1);

use App\Http\Admin\Controllers\ActiveHotelController;
use App\Http\Admin\Controllers\DashboardController;
use App\Http\Admin\Controllers\ForgotPasswordController;
use App\Http\Admin\Controllers\LoginController;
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
});
