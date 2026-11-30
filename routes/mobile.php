<?php

declare(strict_types=1);

use App\Http\Api\Mobile\Controllers\AvailabilityController;
use App\Http\Api\Mobile\Controllers\CatalogController;
use App\Http\Api\Mobile\Controllers\ConfigController;
use App\Http\Api\Mobile\Controllers\HealthController;
use App\Http\Api\Mobile\Controllers\HotelController;
use App\Http\Api\Mobile\Controllers\RoomController;
use Illuminate\Support\Facades\Route;

/*
| API aplikasi mobile. Berkas ini dimuat dengan prefix /api/mobile/v1, awalan nama "mobile.", dan grup middleware "mobile"
| (bootstrap/app.php). Daftar endpoint dan tahapannya: docs/mobile/RENCANA-PENGEMBANGAN.md §4.1.5; rincian field:
| docs/mobile/KONTRAK-API.md. Alamat yang tidak ada dan metode yang salah dijawab galat JSON (ApiExceptions).
*/

// ID di alamat: bilangan bulat positif sampai sembilan digit. Selain itu alamatnya tidak dikenal (404).
$id = '[1-9][0-9]{0,8}';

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
