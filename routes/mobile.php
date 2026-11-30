<?php

declare(strict_types=1);

use App\Http\Api\Mobile\Controllers\ConfigController;
use App\Http\Api\Mobile\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

/*
| API aplikasi mobile. Berkas ini dimuat dengan prefix /api/mobile/v1, awalan nama "mobile.", dan grup middleware "mobile"
| (bootstrap/app.php). Daftar endpoint dan tahapannya: docs/mobile/RENCANA-PENGEMBANGAN.md §4.1.5; rincian field:
| docs/mobile/KONTRAK-API.md. Alamat yang tidak ada dan metode yang salah dijawab galat JSON (ApiExceptions).
*/

Route::get('health', HealthController::class)->name('health');
Route::get('config', ConfigController::class)->name('config');
