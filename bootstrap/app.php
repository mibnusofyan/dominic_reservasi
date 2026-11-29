<?php

declare(strict_types=1);

use App\Http\Controllers\DokuNotificationController;
use App\Http\Middleware\PreventIndexing;
use App\Http\Middleware\RequireSitePassword;
use App\Http\Middleware\ResolveHotel;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('web')
                ->prefix('admin')
                ->name('admin.')
                ->group(__DIR__.'/../routes/admin.php');

            // Alamat situs lama, dialihkan permanen ke situs baru.
            Route::middleware('web')->group(__DIR__.'/../routes/legacy.php');

            // Notifikasi pembayaran dari Doku, di host mana pun: tanpa sesi, cookie, dan token CSRF, karena keasliannya
            // diperiksa lewat tanda tangan. Alamatnya diatur di Back Office Doku. Alamat kedua diduga terdaftar untuk
            // sistem lama (CEK-PRODUKSI.md §4.4), jadi notifikasi tetap diterima sebelum Back Office diganti.
            Route::middleware('throttle:120,1')->group(function (): void {
                Route::post('payments/doku/notification', DokuNotificationController::class)->name('payments.doku.notification');
                Route::post('api/cek-payment-auto', DokuNotificationController::class);
            });

            // Pemicu rekonsiliasi sistem lama dari alamat publik. Rekonsiliasi kini terjadwal (payments:reconcile).
            Route::get('cek-payment', static fn () => response('', 410));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Header keamanan untuk semua jawaban. Dipasang paling luar, supaya halaman galat dari middleware global lain
        // (misalnya mode pemeliharaan) juga mendapatkannya.
        $middleware->prepend(SecurityHeaders::class);

        // Dari proxy yang dipercaya (config/trustedproxy.php) hanya alamat IP pengunjung dan skemanya yang dipakai.
        // X-Forwarded-Host tidak, karena Cloudflare meneruskannya dari pengunjung apa adanya, padahal hotel ditentukan
        // dari nama host.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        // Setiap request web ditentukan dulu hotelnya dari nama host. Sebelum itu, dan sebelum sesi dibuka, kata sandi
        // situs diperiksa bila diatur (staging, config/site.php).
        $middleware->web(prepend: [RequireSitePassword::class, ResolveHotel::class], append: [SetLocale::class, PreventIndexing::class]);

        // Berhenti berlangganan sekali klik dari aplikasi email (List-Unsubscribe-Post) tidak membawa token CSRF;
        // alamatnya bertanda tangan, jadi tetap tidak bisa dipakai untuk member lain.
        $middleware->preventRequestForgery(except: ['unsubscribe/*']);

        $isAdmin = static fn (Request $request): bool => $request->is('admin', 'admin/*');

        // Tamu yang membuka halaman terlindung, dan pengguna login yang membuka halaman login,
        // diarahkan menurut sisi situs yang sedang dibuka.
        $middleware->redirectGuestsTo(
            static fn (Request $request): string => $isAdmin($request) ? route('admin.login') : route('login'),
        );
        $middleware->redirectUsersTo(
            static fn (Request $request): string => $isAdmin($request) ? route('admin.dashboard') : route('home'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Isian yang tidak dikembalikan ke formulir setelah validasi gagal, supaya tidak tersimpan di sesi (database).
        $exceptions->dontFlash(['secret_key']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
