<?php

declare(strict_types=1);

use App\Http\Api\Mobile\Controllers\AccountDeletionPageController;
use App\Http\Api\Mobile\Controllers\FakePaymentController;
use App\Http\Api\Mobile\Controllers\InvoicePageController;
use App\Http\Api\Mobile\Controllers\PaymentReturnController;
use Illuminate\Support\Facades\Route;

/*
| Halaman HTML untuk aplikasi mobile (docs/mobile/KONTRAK-API.md §5.4 dan §7.5), dimuat bootstrap/app.php di luar grup web
| dan di luar API: di host mana pun, tanpa sesi, cookie, dan kunci akses, karena dibuka browser HP dari halaman bayar atau
| dari tautan hapus akun. Halaman ini tidak memakai data hotel dari nama host.
*/

// Kode booking dan nomor tagihan: huruf, angka, dan tanda hubung, misalnya DM-7K3QXM.
$code = '[A-Za-z0-9-]{1,40}';

Route::get('mobile/return/{code}', PaymentReturnController::class)->where('code', $code)->name('mobile.return');

// Invoice PDF untuk browser HP, dengan alamat bertanda tangan dari detail booking (AppLinks::invoiceUrl).
Route::get('mobile/invoice/{code}', InvoicePageController::class)->where('code', $code)->middleware('signed:relative')->name('mobile.invoice');

// Hapus akun tanpa aplikasi (keputusan M-11; docs/mobile/KONTRAK-API.md §7.5), alamat yang didaftarkan di Play Console.
// Pembatasnya sama dengan endpoint akun API: kirim kode per email, dan pemeriksaan kode per email dan IP.
Route::get('mobile/delete-account', [AccountDeletionPageController::class, 'show'])->name('mobile.account.delete');
Route::post('mobile/delete-account', [AccountDeletionPageController::class, 'sendCode'])->middleware('throttle:mobile-code')->name('mobile.account.delete.code');
Route::post('mobile/delete-account/confirm', [AccountDeletionPageController::class, 'destroy'])->middleware('throttle:mobile-auth')->name('mobile.account.delete.confirm');

// Halaman bayar tiruan untuk lokal dan tes, dengan alamat bertanda tangan dari AppLinks.
Route::middleware('signed:relative')->group(function () use ($code): void {
    Route::get('mobile/fake-payment/{invoice}', [FakePaymentController::class, 'show'])->where('invoice', $code)->name('mobile.payments.fake.show');
    Route::post('mobile/fake-payment/{invoice}', [FakePaymentController::class, 'store'])->where('invoice', $code)->name('mobile.payments.fake.store');
});
