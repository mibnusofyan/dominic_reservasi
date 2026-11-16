<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Melarang mesin pencari mengindeks situs di luar produksi (lokal, staging), supaya salinan situs
 * tidak bersaing dengan situs asli di hasil pencarian. Panel admin selalu dilarang diindeks.
 */
final class PreventIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('site.indexable') || $request->is('admin', 'admin/*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
