<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use Illuminate\View\View;

/**
 * Data yang dibutuhkan tata letak situs publik di setiap halaman: hotel yang sedang dibuka,
 * daftar hotel dalam grup untuk menu pindah hotel, dan pilihan bahasa.
 */
final class SiteLayoutComposer
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    public function compose(View $view): void
    {
        $view->with([
            'siteHotel' => $this->currentHotel->get(),
            'siteHotels' => Hotel::query()
                ->where('is_active', true)
                ->with(['media', 'domains' => fn ($query) => $query->where('is_primary', true)])
                ->orderBy('id')
                ->get(),
            'siteLocales' => (array) config('site.locales'),
        ]);
    }
}
