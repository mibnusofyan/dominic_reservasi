<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Middleware;

use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API mobile hanya melayani request bila dinyalakan (config mobile.enabled); selain itu 503 MOBILE_API_DISABLED.
 */
final class EnsureMobileApiEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('mobile.enabled')) {
            throw new ApiError(ErrorCode::MobileApiDisabled);
        }

        return $next($request);
    }
}
