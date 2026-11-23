<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Event;
use App\Domain\Catalog\Promo;
use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Dashboard hotel aktif (matriks fitur E-04): angka utama dan booking lunas terbaru. Setiap bagian hanya tampil bagi staf
 * yang punya hak modulnya, dan semua angka hanya untuk hotel aktif (TL-07).
 *
 * Dashboard lama menghitung semua booking sebagai "transaksi lunas"; di sini yang dihitung booking lunas bulan ini,
 * menurut tanggal booking, karena booking hasil impor tidak menyimpan waktu lunas.
 */
final class DashboardController extends Controller
{
    public const int LATEST = 10;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function __invoke(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $hotel = $this->activeHotel->for($staff);

        if ($hotel === null) {
            return view('admin.dashboard', ['hotel' => null]);
        }

        $today = CarbonImmutable::today();
        $canBookings = $staff->can('bookings.manage');

        return view('admin.dashboard', [
            'hotel' => $hotel,
            'today' => $today,
            'hasModules' => array_any(array_keys(Permissions::MODULES), fn (string $permission): bool => $staff->can($permission)),
            'bookings' => $canBookings ? $this->bookings($hotel, $today) : null,
            'latest' => $canBookings ? $this->latest($hotel) : null,
            'rooms' => $staff->can('rooms.manage') ? $this->rooms($hotel) : null,
            'promos' => $staff->can('promos.manage') ? Promo::query()->where('hotel_id', $hotel->id)->count() : null,
            'events' => $staff->can('events.manage') ? $this->events($hotel, $today) : null,
            'pendingReviews' => $staff->can('reviews.manage')
                ? Review::query()->where('hotel_id', $hotel->id)->where('status', ReviewStatus::Pending)->count()
                : null,
        ]);
    }

    /**
     * Booking lunas yang dibuat bulan ini beserta nilai tagihannya, booking yang menunggu bayar, dan check-in hari ini.
     *
     * @return array{paid: int, value: int, pending: int, check_ins: int}
     */
    private function bookings(Hotel $hotel, CarbonImmutable $today): array
    {
        $query = fn (): Builder => Booking::query()->where('hotel_id', $hotel->id);
        $paid = $query()->where('status', BookingStatus::Paid)->where('created_at', '>=', $today->startOfMonth())
            ->toBase()->selectRaw('COUNT(*) AS total, COALESCE(SUM(total + payment_fee), 0) AS value')->first();

        return [
            'paid' => (int) ($paid->total ?? 0),
            'value' => (int) ($paid->value ?? 0),
            'pending' => $query()->where('status', BookingStatus::Pending)->count(),
            'check_ins' => $query()->where('status', BookingStatus::Paid)->where('check_in_date', $today->toDateString())->count(),
        ];
    }

    /**
     * @return Collection<int, Booking>
     */
    private function latest(Hotel $hotel): Collection
    {
        return Booking::query()->where('hotel_id', $hotel->id)->where('status', BookingStatus::Paid)->with('rooms')
            ->latest('created_at')->latest('id')->limit(self::LATEST)->get();
    }

    /**
     * Kamar yang bisa dipesan dan yang sedang nonaktif; kamar yang sudah dihapus tidak dihitung.
     *
     * @return array{active: int, inactive: int}
     */
    private function rooms(Hotel $hotel): array
    {
        $counts = Room::query()->where('hotel_id', $hotel->id)->toBase()
            ->selectRaw('SUM(is_active = 1) AS active, SUM(is_active = 0) AS inactive')->first();

        return ['active' => (int) ($counts->active ?? 0), 'inactive' => (int) ($counts->inactive ?? 0)];
    }

    /**
     * Semua event dan event yang belum lewat: tanggal selesainya, atau tanggal mulainya bila tanpa tanggal selesai, hari
     * ini atau sesudahnya. Event tanpa tanggal tidak dihitung sebagai event mendatang.
     *
     * @return array{total: int, upcoming: int}
     */
    private function events(Hotel $hotel, CarbonImmutable $today): array
    {
        $query = fn (): Builder => Event::query()->where('hotel_id', $hotel->id);

        return [
            'total' => $query()->count(),
            'upcoming' => $query()->whereRaw('COALESCE(ends_on, starts_on) >= ?', [$today->toDateString()])->count(),
        ];
    }
}
