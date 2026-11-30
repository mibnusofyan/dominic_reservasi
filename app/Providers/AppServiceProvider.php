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
use App\View\Composers\SiteLayoutComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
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
    }
}
