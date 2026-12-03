<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menentukan hotel dari nama host request.
 *
 * Host situs grup dibaca dari konfigurasi; host hotel dibaca dari tabel hotel_domains.
 * Host yang tidak dikenal, atau milik hotel yang tidak aktif, dijawab 404.
 *
 * Kunjungan GET dan HEAD ke domain kedua sebuah hotel, yang ditambahkan super admin di panel, dialihkan permanen
 * ke domain utamanya, supaya mesin pencari tidak melihat dua situs kembar. Permintaan lain, seperti kiriman formulir,
 * tetap dilayani di domain kedua, karena pengalihan 301 mengubahnya menjadi GET dan isinya hilang.
 */
final class ResolveHotel
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());

        /** @var list<string> $landingHosts */
        $landingHosts = config('tenancy.landing_hosts');

        $hotel = null;

        if (! in_array($host, $landingHosts, true)) {
            $hotel = Hotel::query()
                ->where('is_active', true)
                ->whereHas('domains', fn ($query) => $query->where('host', $host))
                ->with('domains')
                ->first();

            abort_if($hotel === null, 404);

            if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && $this->isSecondaryDomain($hotel, $host)) {
                return redirect()->to($hotel->url().$request->getRequestUri(), 301);
            }
        }

        $this->currentHotel->set($hotel);
        View::share('currentHotel', $hotel);

        return $next($request);
    }

    /**
     * Host ini domain kedua hotel, dan domain utamanya berada di bawah induk yang sama, misalnya dua subdomain
     * dominicgroups.com. Syarat induk yang sama menjaga lokal dan staging
     * agar tidak dialihkan ke situs produksi bila domain utama di databasenya masih domain produksi.
     */
    private function isSecondaryDomain(Hotel $hotel, string $host): bool
    {
        $primary = $hotel->domains->firstWhere('is_primary', true);

        return $primary !== null
            && $primary->host !== $host
            && Str::after($primary->host, '.') === Str::after($host, '.');
    }
}
