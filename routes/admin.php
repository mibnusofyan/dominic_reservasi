<?php

declare(strict_types=1);

use App\Http\Admin\Controllers\ActiveHotelController;
use App\Http\Admin\Controllers\ActivityLogController;
use App\Http\Admin\Controllers\BookingController;
use App\Http\Admin\Controllers\DashboardController;
use App\Http\Admin\Controllers\EventController;
use App\Http\Admin\Controllers\FacilityController;
use App\Http\Admin\Controllers\ForgotPasswordController;
use App\Http\Admin\Controllers\GalleryCategoryController;
use App\Http\Admin\Controllers\GalleryPhotoController;
use App\Http\Admin\Controllers\HomeContentController;
use App\Http\Admin\Controllers\HotelController;
use App\Http\Admin\Controllers\HotelDomainController;
use App\Http\Admin\Controllers\LoginController;
use App\Http\Admin\Controllers\LoyaltyTierController;
use App\Http\Admin\Controllers\MemberController;
use App\Http\Admin\Controllers\PackageController;
use App\Http\Admin\Controllers\PaymentSettingsController;
use App\Http\Admin\Controllers\PositionController;
use App\Http\Admin\Controllers\PromoCodeController;
use App\Http\Admin\Controllers\PromoController;
use App\Http\Admin\Controllers\RateController;
use App\Http\Admin\Controllers\ResetPasswordController;
use App\Http\Admin\Controllers\ReviewController;
use App\Http\Admin\Controllers\RoomController;
use App\Http\Admin\Controllers\RoomImageController;
use App\Http\Admin\Controllers\RoomTypeController;
use App\Http\Admin\Controllers\SliderController;
use App\Http\Admin\Controllers\StaffController;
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

    // Member: tamu hotel aktif, tambah member, dan tautan pengaturan password (matriks fitur E-19, E-20), untuk staf yang
    // punya hak member.
    Route::middleware('can:members.manage')->prefix('members')->name('members.')->group(function (): void {
        Route::get('/', [MemberController::class, 'index'])->name('index');
        Route::get('create', [MemberController::class, 'create'])->name('create');
        Route::post('/', [MemberController::class, 'store'])->name('store');
        Route::get('{member}', [MemberController::class, 'show'])->whereNumber('member')->name('show');
        Route::post('{member}/password-link', [MemberController::class, 'sendPasswordLink'])->whereNumber('member')->name('password-link');
    });

    // Kode promo hotel aktif dan kode untuk semua hotel (matriks fitur E-17), untuk staf yang punya hak kode promo.
    Route::middleware('can:promo-codes.manage')->prefix('promo-codes')->name('promo-codes.')->group(function (): void {
        Route::get('/', [PromoCodeController::class, 'index'])->name('index');
        Route::get('create', [PromoCodeController::class, 'create'])->name('create');
        Route::post('/', [PromoCodeController::class, 'store'])->name('store');
        Route::get('{promoCode}/edit', [PromoCodeController::class, 'edit'])->whereNumber('promoCode')->name('edit');
        Route::put('{promoCode}', [PromoCodeController::class, 'update'])->whereNumber('promoCode')->name('update');
        Route::delete('{promoCode}', [PromoCodeController::class, 'destroy'])->whereNumber('promoCode')->name('destroy');
    });

    // Moderasi dan balasan ulasan hotel aktif (matriks fitur E-18), untuk staf yang punya hak ulasan.
    Route::middleware('can:reviews.manage')->prefix('reviews')->name('reviews.')->group(function (): void {
        Route::get('/', [ReviewController::class, 'index'])->name('index');
        Route::post('{review}/publish', [ReviewController::class, 'publish'])->whereNumber('review')->name('publish');
        Route::post('{review}/hide', [ReviewController::class, 'hide'])->whereNumber('review')->name('hide');
        Route::put('{review}/reply', [ReviewController::class, 'reply'])->whereNumber('review')->name('reply');
    });

    // Aturan diskon tamu berulang untuk seluruh grup (matriks fitur B-12, E-17), hanya untuk super admin.
    Route::middleware('can:loyalty-tiers.manage')->prefix('loyalty-tiers')->name('loyalty-tiers.')->group(function (): void {
        Route::get('/', [LoyaltyTierController::class, 'index'])->name('index');
        Route::post('/', [LoyaltyTierController::class, 'store'])->name('store');
        Route::put('{tier}', [LoyaltyTierController::class, 'update'])->whereNumber('tier')->name('update');
        Route::delete('{tier}', [LoyaltyTierController::class, 'destroy'])->whereNumber('tier')->name('destroy');
    });

    // Data, gambar, domain, dan status hotel (matriks fitur E-22), hanya untuk super admin.
    Route::middleware('can:hotel-settings.manage')->prefix('hotels')->name('hotels.')->group(function (): void {
        Route::get('/', [HotelController::class, 'index'])->name('index');
        Route::get('create', [HotelController::class, 'create'])->name('create');
        Route::post('/', [HotelController::class, 'store'])->name('store');
        Route::get('{hotel}/edit', [HotelController::class, 'edit'])->whereNumber('hotel')->name('edit');
        Route::put('{hotel}', [HotelController::class, 'update'])->whereNumber('hotel')->name('update');
        Route::post('{hotel}/domains', [HotelDomainController::class, 'store'])->whereNumber('hotel')->name('domains.store');
        Route::put('{hotel}/domains/{domain}/primary', [HotelDomainController::class, 'makePrimary'])->whereNumber(['hotel', 'domain'])->name('domains.primary');
        Route::delete('{hotel}/domains/{domain}', [HotelDomainController::class, 'destroy'])->whereNumber(['hotel', 'domain'])->name('domains.destroy');
    });

    // Akun Doku (matriks fitur E-23): biaya admin, batas bayar, kredensial, dan akun khusus hotel, hanya untuk super admin.
    // Kredensial baru dicoba ke Doku sebelum disimpan, jadi formulirnya dibatasi.
    Route::middleware('can:payment-settings.manage')->prefix('payment-settings')->name('payment-settings.')->group(function (): void {
        Route::get('/', [PaymentSettingsController::class, 'index'])->name('index');
        Route::post('/', [PaymentSettingsController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::put('{account}', [PaymentSettingsController::class, 'update'])->whereNumber('account')->name('update');
        Route::put('{account}/credentials', [PaymentSettingsController::class, 'credentials'])->whereNumber('account')
            ->middleware('throttle:10,1')->name('credentials');
        Route::put('{account}/status', [PaymentSettingsController::class, 'status'])->whereNumber('account')->name('status');
    });

    // Akun staf serta posisi dan haknya (matriks fitur E-21), hanya untuk super admin.
    Route::middleware('can:access.manage')->group(function (): void {
        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::get('staff/create', [StaffController::class, 'create'])->name('staff.create');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::get('staff/{staff}/edit', [StaffController::class, 'edit'])->whereNumber('staff')->name('staff.edit');
        Route::put('staff/{staff}', [StaffController::class, 'update'])->whereNumber('staff')->name('staff.update');
        Route::post('staff/{staff}/password-link', [StaffController::class, 'sendPasswordLink'])->whereNumber('staff')->name('staff.password-link');

        Route::get('positions', [PositionController::class, 'index'])->name('positions.index');
        Route::get('positions/create', [PositionController::class, 'create'])->name('positions.create');
        Route::post('positions', [PositionController::class, 'store'])->name('positions.store');
        Route::get('positions/{position}/edit', [PositionController::class, 'edit'])->whereNumber('position')->name('positions.edit');
        Route::put('positions/{position}', [PositionController::class, 'update'])->whereNumber('position')->name('positions.update');
        Route::delete('positions/{position}', [PositionController::class, 'destroy'])->whereNumber('position')->name('positions.destroy');
    });

    // Semua jejak perubahan dalam satu daftar (matriks fitur E-26), hanya untuk super admin.
    Route::get('activity-log', [ActivityLogController::class, 'index'])->middleware('can:activity-log.view')->name('activity-log.index');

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

    // Fasilitas, paket, dan promo (matriks fitur E-16), masing-masing untuk staf yang punya hak modulnya.
    foreach (['facilities' => FacilityController::class, 'packages' => PackageController::class, 'promos' => PromoController::class] as $module => $controller) {
        Route::middleware('can:'.$module.'.manage')->prefix($module)->name($module.'.')->group(function () use ($controller): void {
            Route::get('/', [$controller, 'index'])->name('index');
            Route::get('create', [$controller, 'create'])->name('create');
            Route::post('/', [$controller, 'store'])->name('store');
            Route::get('{item}/edit', [$controller, 'edit'])->whereNumber('item')->name('edit');
            Route::put('{item}', [$controller, 'update'])->whereNumber('item')->name('update');
            Route::post('{item}/move', [$controller, 'move'])->whereNumber('item')->name('move');
            Route::delete('{item}', [$controller, 'destroy'])->whereNumber('item')->name('destroy');
        });
    }

    // Galeri: kategori utama, subkategori, dan foto (matriks fitur E-16, A-06), untuk staf yang punya hak galeri.
    Route::middleware('can:gallery.manage')->prefix('gallery')->name('gallery.')->group(function (): void {
        Route::get('/', [GalleryCategoryController::class, 'index'])->name('index');
        Route::post('categories', [GalleryCategoryController::class, 'store'])->name('categories.store');
        Route::get('categories/{category}', [GalleryCategoryController::class, 'show'])->whereNumber('category')->name('categories.show');
        Route::put('categories/{category}', [GalleryCategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
        Route::post('categories/{category}/move', [GalleryCategoryController::class, 'move'])->whereNumber('category')->name('categories.move');
        Route::delete('categories/{category}', [GalleryCategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');
        Route::post('categories/{category}/photos', [GalleryPhotoController::class, 'store'])->whereNumber('category')->name('photos.store');
        Route::get('photos/{photo}/edit', [GalleryPhotoController::class, 'edit'])->whereNumber('photo')->name('photos.edit');
        Route::put('photos/{photo}', [GalleryPhotoController::class, 'update'])->whereNumber('photo')->name('photos.update');
        Route::post('photos/{photo}/move', [GalleryPhotoController::class, 'move'])->whereNumber('photo')->name('photos.move');
        Route::delete('photos/{photo}', [GalleryPhotoController::class, 'destroy'])->whereNumber('photo')->name('photos.destroy');
    });

    // Event dan berita (matriks fitur E-16), untuk staf yang punya hak event.
    Route::middleware('can:events.manage')->group(function (): void {
        Route::get('events', [EventController::class, 'index'])->name('events.index');
        Route::get('events/create', [EventController::class, 'create'])->name('events.create');
        Route::post('events', [EventController::class, 'store'])->name('events.store');
        Route::get('events/{event}/edit', [EventController::class, 'edit'])->whereNumber('event')->name('events.edit');
        Route::put('events/{event}', [EventController::class, 'update'])->whereNumber('event')->name('events.update');
        Route::delete('events/{event}', [EventController::class, 'destroy'])->whereNumber('event')->name('events.destroy');
    });
});
