<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Hotel\CurrentHotel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Untuk halaman yang hanya ada di situs hotel. Di host situs grup, halaman ini dijawab 404.
 */
final class RequireHotel
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->currentHotel->isLanding(), 404);

        return $next($request);
    }
}
