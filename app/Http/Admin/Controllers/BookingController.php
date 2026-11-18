<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingNotifier;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Admin\Filters\BookingFilter;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Booking hotel aktif di panel admin (matriks fitur E-05, E-27). Hanya booking hotel yang sedang dikelola staf; booking
 * hotel lain dijawab 404 walau kodenya diketahui (TL-07). Hak aksesnya permission bookings.manage (routes/admin.php).
 */
final class BookingController extends Controller
{
    private const int PER_PAGE = 25;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    /**
     * Semua booking hotel aktif, terbaru lebih dulu; sistem lama hanya menampilkan 100 booking terbaru.
     */
    public function index(Request $request): View
    {
        $hotel = $this->hotel($request);
        $filter = BookingFilter::fromRequest($request);

        return view('admin.bookings.index', [
            'filter' => $filter,
            'roomTypes' => RoomType::query()->where('hotel_id', $hotel->id)->orderBy('name')->get(['id', 'name']),
            'bookings' => $filter->apply(Booking::query()->where('hotel_id', $hotel->id))
                ->with('rooms')
                ->latest('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString(),
        ]);
    }

    /**
     * Rincian satu booking beserta riwayat tagihannya (E-27).
     */
    public function show(Request $request, BookingNotifier $notifier, string $code): View
    {
        $booking = Booking::query()
            ->where('code', $code)
            ->where('hotel_id', $this->hotel($request)->id)
            ->with(['hotel.domains', 'member', 'rooms', 'nights', 'discounts', 'payments', 'review'])
            ->firstOrFail();

        return view('admin.bookings.show', [
            'booking' => $booking,
            'payments' => $booking->payments->sortByDesc('id')->values(),
            'invoiceUrl' => $booking->status === BookingStatus::Paid ? $notifier->invoiceUrl($booking) : null,
            'backUrl' => $this->backToList(),
        ]);
    }

    /**
     * Kembali ke daftar dengan filter yang tadi dipakai, bila staf datang dari daftar booking.
     */
    private function backToList(): string
    {
        $list = route('admin.bookings.index');
        $previous = url()->previous();

        return $previous === $list || str_starts_with($previous, $list.'?') ? $previous : $list;
    }

    private function hotel(Request $request): Hotel
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $hotel = $this->activeHotel->for($staff);

        abort_if($hotel === null, 403, 'Akun Anda belum ditugaskan ke hotel mana pun.');

        return $hotel;
    }
}
