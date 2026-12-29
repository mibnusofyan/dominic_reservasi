<?php

declare(strict_types=1);

use App\Http\Api\Mobile\Middleware\EnsureMobileApiEnabled;
use App\Http\Api\Mobile\Middleware\RequireApiAccessKey;
use App\Http\Api\Mobile\Middleware\SetApiLocale;
use App\Http\Api\Mobile\Support\ApiExceptions;
use App\Http\Controllers\DokuNotificationController;
use App\Http\Controllers\FaviconController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\PreventIndexing;
use App\Http\Middleware\RequireSitePassword;
use App\Http\Middleware\ResolveHotel;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::get('webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.verify');
            Route::post('webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('whatsapp.receive');

            // Favicon per host: memakai konversi logo hotel aktif atau ikon grup, tanpa sesi supaya bisa di-cache.
            Route::middleware([RequireSitePassword::class, ResolveHotel::class, PreventIndexing::class])
                ->get('favicon.ico', FaviconController::class)
                ->name('favicon');

            Route::middleware('web')
                ->prefix('admin')
                ->name('admin.')
                ->group(__DIR__.'/../routes/admin.php');

            // Alamat situs lama, dialihkan permanen ke situs baru.
            Route::middleware('web')->group(__DIR__.'/../routes/legacy.php');

            // API aplikasi mobile (docs/mobile/RENCANA-PENGEMBANGAN.md), di luar grup web: tanpa sesi, cookie, token CSRF,
            // dan hotel dari nama host. Hotel dipilih lewat parameter, dan member dikenali dari token Bearer.
            Route::middleware('mobile')
                ->prefix('api/mobile/v1')
                ->name('mobile.')
                ->group(__DIR__.'/../routes/mobile.php');

            // Halaman untuk booking aplikasi mobile: kembali dari halaman bayar ke aplikasi (keputusan M-09) dan halaman
            // bayar tiruan untuk lokal dan tes. Di luar grup web dan di luar API: tanpa sesi dan tanpa kunci akses API.
            Route::middleware(SetApiLocale::class)->group(__DIR__.'/../routes/mobile-pages.php');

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

        // Notifikasi Doku tetap diterima selama mode pemeliharaan (php artisan down), supaya pembayaran yang terjadi saat
        // situs ditutup tetap tercatat, termasuk pembayaran uji di balik halaman pemeliharaan saat cutover
        // (RUNBOOK-CUTOVER.md). Daftar ini ikut ditulis ke berkas down, jadi halaman pemeliharaan yang dirender lebih dulu
        // (--render) juga meloloskannya.
        $middleware->preventRequestsDuringMaintenance(except: ['payments/doku/notification', 'api/cek-payment-auto']);

        // Setiap request web ditentukan dulu hotelnya dari nama host. Sebelum itu, dan sebelum sesi dibuka, kata sandi
        // situs diperiksa bila diatur (staging, config/site.php).
        $middleware->web(prepend: [RequireSitePassword::class, ResolveHotel::class], append: [SetLocale::class, PreventIndexing::class]);

        // API aplikasi mobile: bahasa dari Accept-Language lebih dulu, supaya galat sesudahnya juga berbahasa tamu; lalu
        // saklar API, kunci akses staging (pengganti kata sandi situs), dan batas permintaan per IP.
        $middleware->group('mobile', [
            SetApiLocale::class,
            EnsureMobileApiEnabled::class,
            RequireApiAccessKey::class,
            'throttle:mobile-read',
            SubstituteBindings::class,
        ]);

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
        // Webhook tetap memberi galat ringkas saat tunnel demo terhubung ke aplikasi lokal dalam mode debug.
        $exceptions->render(static function (Throwable $error, Request $request) {
            if ($request->is('webhooks/whatsapp')) {
                return response('', $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500);
            }

            return null;
        });

        // Isian yang tidak dikembalikan ke formulir setelah validasi gagal, supaya tidak tersimpan di sesi (database).
        $exceptions->dontFlash(['secret_key']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Galat di bawah /api/mobile memakai format kontrak API mobile ({"error": {"code", "message", "fields"}}), termasuk
        // alamat yang tidak ada dan metode yang salah. Galat lain tetap memakai jawaban bawaan di atas.
        $exceptions->render(
            static fn (Throwable $exception, Request $request) => ApiExceptions::handles($request) ? ApiExceptions::render($exception) : null,
        );
    })->create();
