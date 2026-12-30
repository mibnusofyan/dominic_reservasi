<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Hotel\CurrentHotel;
use App\Domain\Member\Member;
use App\Domain\Member\MemberUserProvider;
use App\Domain\Payment\Doku\DokuGateway;
use App\Domain\Payment\FakePaymentGateway;
use App\Domain\Payment\PaymentGateway;
use App\Domain\Payment\UnconfiguredGateway;
use App\Domain\Staff\Staff;
use App\Http\Api\Mobile\Support\DeviceTokens;
use App\View\Composers\SiteLayoutComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu objek per request, supaya hotel dari request sebelumnya tidak terbawa (antrean, Octane).
        $this->app->scoped(CurrentHotel::class);

        // Penyedia pembayaran menurut config/payment.php. Pembayaran tiruan ditolak di produksi; nilai yang tidak
        // dikenal membuat checkout menolak dengan pesan pembayaran belum tersedia.
        $this->app->bind(PaymentGateway::class, static function (Application $app): PaymentGateway {
            return match (config('payment.gateway')) {
                'doku' => $app->make(DokuGateway::class),
                'fake' => $app->isProduction()
                    ? throw new LogicException('Pembayaran tiruan tidak boleh dipakai di produksi.')
                    : new FakePaymentGateway,
                default => new UnconfiguredGateway,
            };
        });
    }

    public function boot(): void
    {
        // Argumen fungsi tidak ikut tercatat di jejak galat. Bila php.ini server mencatatnya, nomor dan potongan pesan tamu
        // WhatsApp masuk ke log dan tabel failed_jobs saat database gagal.
        ini_set('zend.exception_ignore_args', '1');

        // Di luar produksi, kesalahan diam-diam pada model dijadikan error: relasi yang dimuat
        // tanpa sengaja (N+1), atribut yang tidak ada, dan atribut yang dibuang saat pengisian massal.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Tata letak situs dan beranda grup sama-sama memerlukan daftar hotel.
        View::composer(['components.layouts.site', 'landing.home'], SiteLayoutComposer::class);

        // Super admin lolos semua pemeriksaan hak; role lain diperiksa per permission.
        Gate::before(static fn (mixed $user): ?bool => $user instanceof Staff && $user->isSuperAdmin() ? true : null);

        // Aturan diskon tamu berulang berlaku untuk seluruh grup, jadi bukan permission yang bisa diberikan ke role hotel:
        // hanya super admin, yang sudah diloloskan di atas.
        Gate::define('loyalty-tiers.manage', static fn (Staff $staff): bool => $staff->isSuperAdmin());

        // Akun staf dan posisi: siapa pun yang bisa mengatur hak akses bisa memberi dirinya semua hak, jadi hanya super
        // admin. Namanya sengaja bukan staff.manage, permission hasil impor yang tidak dipakai: paket permission memeriksa
        // permission bernama sama sebelum gate ini, sehingga role yang kebetulan memilikinya akan lolos.
        Gate::define('access.manage', static fn (Staff $staff): bool => $staff->isSuperAdmin());

        // Data, domain, dan status hotel, seperti di sistem lama hanya super admin. Bukan hotels.manage: permission hasil
        // impor itu dipakai untuk konten beranda hotel aktif.
        Gate::define('hotel-settings.manage', static fn (Staff $staff): bool => $staff->isSuperAdmin());

        // Biaya admin dan batas bayar akun Doku berlaku untuk seluruh grup atau satu hotel, dan data impor tidak punya hak
        // untuk pembayaran: hanya super admin.
        Gate::define('payment-settings.manage', static fn (Staff $staff): bool => $staff->isSuperAdmin());

        // Log aktivitas memuat perubahan di semua hotel, termasuk hak akses dan data member: hanya super admin.
        Gate::define('activity-log.view', static fn (Staff $staff): bool => $staff->isSuperAdmin());

        // Akun member: juga menerima password MD5 dari sistem lama, lalu menggantinya saat login.
        Auth::provider('members', static fn (Application $app): MemberUserProvider => new MemberUserProvider($app->make('hash'), Member::class));

        // Batas permintaan semua endpoint API mobile, per IP. Cukup longgar untuk banyak ponsel di belakang satu IP
        // operator seluler (CGNAT); endpoint akun dan booking mendapat batas sendiri yang lebih ketat.
        RateLimiter::for('mobile-read', static fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->ip()));

        // Endpoint akun API mobile yang memeriksa password atau kode (KONTRAK-API.md §4.5): per endpoint, untuk satu email
        // atau member dari satu IP, dan dari satu IP.
        RateLimiter::for('mobile-auth', static fn (Request $request): array => [
            Limit::perMinute(5)->by(self::mobileAccountKey($request).'|'.$request->ip()),
            Limit::perHour(20)->by($request->method().' '.$request->path().'|'.$request->ip()),
        ]);

        // Endpoint akun API mobile yang mengirim kode ke email: per endpoint untuk satu email atau member, dan dari satu IP.
        // Jeda 60 detik antar kode diperiksa MemberAuthCodes.
        RateLimiter::for('mobile-code', static fn (Request $request): array => [
            Limit::perHour(5)->by(self::mobileAccountKey($request)),
            Limit::perHour(20)->by($request->method().' '.$request->path().'|'.$request->ip()),
        ]);

        // Pemesanan API mobile (KONTRAK-API.md §5.6), per member: membuat booking, dan cek status bayar yang bisa bertanya
        // ke Doku.
        RateLimiter::for('mobile-booking', static fn (Request $request): Limit => Limit::perHour(10)
            ->by('booking|'.$request->user('mobile')?->getAuthIdentifier()));
        RateLimiter::for('mobile-payment-status', static fn (Request $request): Limit => Limit::perMinute(20)
            ->by('payment-status|'.$request->user('mobile')?->getAuthIdentifier()));

        // Token aplikasi mobile yang 14 hari tidak dipakai ditolak (keputusan M-08); masa berlaku 30 hari diperiksa Sanctum.
        Sanctum::authenticateAccessTokensUsing(DeviceTokens::isUsable(...));

        // Pastikan folder sementara dan cache huruf dompdf di storage sudah ada saat PDF dibuat (config/dompdf.php).
        $this->app->beforeResolving('dompdf', static function (): void {
            foreach (['temp_dir', 'font_dir', 'font_cache'] as $key) {
                $path = config('dompdf.options.'.$key);

                if (is_string($path) && $path !== '') {
                    File::ensureDirectoryExists($path);
                }
            }
        });
    }

    /**
     * Endpoint dan pemilik permintaan akun API mobile: member yang masuk, atau email yang dikirim dalam huruf kecil.
     */
    private static function mobileAccountKey(Request $request): string
    {
        $email = $request->input('email');
        $subject = $request->user('mobile')?->getAuthIdentifier() ?? (is_string($email) ? strtolower(trim($email)) : '');

        return $request->method().' '.$request->path().'|'.$subject;
    }
}
