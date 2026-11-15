<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\RoomController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('lang/{locale}', LocaleController::class)->name('locale.switch');

// Halaman situs hotel. Di host situs grup, halaman ini dijawab 404.
Route::get('rooms', [RoomController::class, 'index'])->name('rooms.index');
