<?php

declare(strict_types=1);

use App\Http\Controllers\LegacyRedirectController;
use App\Http\Middleware\RequireHotel;
use Illuminate\Support\Facades\Route;

/*
| Alamat situs lama yang dialihkan permanen (301) ke situs baru. Daftar alamat diambil dari route
| sistem lama (routes/web.php dan routes/web_landing.php).
|
| Tidak dialihkan: events_api dan facilities_api (keluaran untuk aplikasi mobile lama, keputusan K-08).
*/

Route::middleware(RequireHotel::class)->group(function (): void {
    // Halaman yang hanya berganti alamat.
    Route::permanentRedirect('promo', '/promos');
    Route::permanentRedirect('galery', '/facilities');

    // Halaman untuk aplikasi mobile lama dan pembagian area kamar yang sudah dihapus (matriks fitur A-04, A-13).
    Route::permanentRedirect('promo-mobile', '/promos');
    Route::permanentRedirect('events-mobile', '/events');
    Route::permanentRedirect('facilities-mobile', '/facilities');
    Route::permanentRedirect('building-mobile', '/rooms');
    Route::permanentRedirect('building-area', '/rooms');
    Route::permanentRedirect('cottages-area', '/rooms');

    // Pencarian kamar lama. Daftar kamar baru memuat formulir cari yang sama.
    Route::permanentRedirect('reservasi-online', '/rooms');
    Route::permanentRedirect('reservasi-online-mobile', '/rooms');
    Route::get('reservasi-online/{sort}', fn () => redirect()->route('rooms.index', status: 301));

    Route::get('facilities/{name}', fn () => redirect()->route('facilities.index', status: 301));

    Route::get('room/detail-room/{first}/{second}', [LegacyRedirectController::class, 'room']);
    Route::get('room/detail-room-mobile/{first}/{second}', [LegacyRedirectController::class, 'room']);
    Route::get('reservasi-room-detail/{id}', [LegacyRedirectController::class, 'roomById']);
    Route::get('detail-reservasi/{id}', [LegacyRedirectController::class, 'roomById']);

    Route::get('event-details/{id}', [LegacyRedirectController::class, 'event']);
    Route::get('event-details-mobile/{id}', [LegacyRedirectController::class, 'event']);

    Route::get('galery/{id}', [LegacyRedirectController::class, 'gallery']);

    // Detail dan invoice booking. Halaman lama tidak memeriksa pemilik booking; halaman baru hanya untuk pemiliknya,
    // jadi perlu masuk. Tautan invoice lama tidak bertanda tangan, jadi membawa ke halaman booking, tempat invoice
    // bisa diunduh.
    Route::get('detail-booking/{code}', fn (string $code) => redirect()->route('bookings.show', ['code' => $code], 301));
    Route::get('invoice/booking/{code}', fn (string $code) => redirect()->route('bookings.show', ['code' => $code], 301));
    // Keluaran JSON lama untuk tombol bayar di riwayat; tombol bayar kini ada di riwayat booking.
    Route::permanentRedirect('detail-booking-pay', '/bookings');
    // Checkout lama bergantung pada pencarian yang disimpan di sesi; checkout baru dimulai dari pencarian kamar.
    Route::permanentRedirect('reservasi-checkout', '/rooms');
});

// Riwayat booking ada di semua host.
Route::permanentRedirect('history', '/bookings');

// Gambar lama berlaku di semua host, karena email lama memuat gambar dari situs grup maupun situs hotel.
Route::get('assets/{path}', [LegacyRedirectController::class, 'image'])->where('path', '(?:images|thumbnail)/.+');

// Masuk dan keluar member, di situs grup dan situs hotel. Keluar di situs baru memerlukan formulir (POST),
// jadi alamat keluar lama hanya membawa ke beranda.
Route::permanentRedirect('login-member', '/login');
Route::permanentRedirect('logout-member', '/');
Route::permanentRedirect('registrasi', '/register');

// Login Facebook dihapus (K-06); member terkait masuk lewat lupa password. Alamat login Google tetap sama.
Route::permanentRedirect('facebook/auth', '/login');
Route::permanentRedirect('facebook/callback', '/login');

// Lupa password. Token dari email sistem lama tidak berlaku di sistem baru, jadi tautannya membawa ke
// halaman untuk meminta tautan baru.
Route::permanentRedirect('reset/password/member', '/forgot-password');
Route::get('reset/insert-new-form/{token}', fn () => redirect()->route('password.request', status: 301));

// Profil member. Situs grup lama mengalihkan /profil ke profil di situs hotel; profil baru ada di semua host
// dengan alamat /profile.
Route::permanentRedirect('profil', '/profile');

// Tautan berhenti berlangganan di email lama memuat alamat email, sehingga bisa dipakai untuk akun siapa pun.
// Tautan itu kini membuka penjelasan cara berhenti berlangganan lewat profil, tanpa membawa alamat emailnya.
Route::get('un-subscribe/{mail}', fn () => redirect()->route('unsubscribe.info', status: 301))->where('mail', '.*');
