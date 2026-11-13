<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Hotel\CurrentHotel;
use App\Domain\Hotel\Hotel;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menentukan hotel dari nama host request.
 *
 * Host situs grup dibaca dari konfigurasi; host hotel dibaca dari tabel hotel_domains.
 * Host yang tidak dikenal, atau milik hotel yang tidak aktif, dijawab 404.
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
                ->first();

            abort_if($hotel === null, 404);
        }

        $this->currentHotel->set($hotel);
        View::share('currentHotel', $hotel);

        return $next($request);
    }
}
