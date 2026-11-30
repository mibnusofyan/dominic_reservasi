<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Middleware;

use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kunci akses API di luar produksi (config mobile.access_key, keputusan M-10), pengganti kata sandi situs untuk staging:
 * HTTP Basic tidak bisa dipakai bersama token Bearer aplikasi. Bila kuncinya diatur, request tanpa header X-Api-Key yang
 * cocok dijawab 403 ACCESS_KEY_INVALID. Di produksi pemeriksaan ini tidak pernah berjalan.
 */
final class RequireApiAccessKey
{
    public const string HEADER = 'X-Api-Key';

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('mobile.access_key');

        if (app()->isProduction() || $key === '') {
            return $next($request);
        }

        // Dibandingkan dengan waktu yang tidak bergantung pada isinya.
        if (! hash_equals($key, (string) $request->headers->get(self::HEADER, ''))) {
            throw new ApiError(ErrorCode::AccessKeyInvalid);
        }

        return $next($request);
    }
}
