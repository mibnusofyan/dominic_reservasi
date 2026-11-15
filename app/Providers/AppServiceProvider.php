<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Hotel\CurrentHotel;
use App\Domain\Staff\Staff;
use App\View\Composers\SiteLayoutComposer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu objek per request, supaya hotel dari request sebelumnya tidak terbawa (antrean, Octane).
        $this->app->scoped(CurrentHotel::class);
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
    }
}
