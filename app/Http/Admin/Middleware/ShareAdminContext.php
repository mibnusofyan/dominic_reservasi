<?php

declare(strict_types=1);

namespace App\Http\Admin\Middleware;

use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Untuk halaman panel admin yang sudah login: mengeluarkan staf yang dinonaktifkan,
 * lalu menyediakan staf, hotel aktif, dan daftar hotelnya untuk tata letak admin.
 */
final class ShareAdminContext
{
    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        if (! $staff->is_active) {
            Auth::guard('staff')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login');
        }

        View::share([
            'adminStaff' => $staff,
            'adminHotels' => $staff->accessibleHotels(),
            'adminActiveHotel' => $this->activeHotel->for($staff),
        ]);

        return $next($request);
    }
}
