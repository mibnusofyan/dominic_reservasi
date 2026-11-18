<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingChanged;
use App\Domain\Booking\BookingHistory;
use App\Domain\Booking\BookingNotifier;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancelBooking;
use App\Domain\Catalog\RoomType;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Admin\Exports\BookingsExport;
use App\Http\Admin\Filters\BookingFilter;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Booking hotel aktif di panel admin (matriks fitur E-05, E-06, E-26, E-27, E-28). Hanya booking hotel yang sedang
 * dikelola staf; booking hotel lain dijawab 404 walau kodenya diketahui (TL-07). Hak aksesnya permission
 * bookings.manage (routes/admin.php).
 */
final class BookingController extends Controller
{
    private const int PER_PAGE = 25;

    private const string EXPORT_MEMORY = '512M';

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
     * Booking yang cocok dengan filter daftar sebagai berkas Excel (E-06): semua baris, bukan hanya satu halaman.
     */
    public function export(Request $request): BinaryFileResponse
    {
        $hotel = $this->hotel($request);

        // PhpSpreadsheet menyimpan seluruh lembar di memori, sekitar 15 KB per baris (4.308 baris ≈ 64 MB, diukur
        // 18 November 2026). Batasnya dinaikkan khusus untuk ekspor, supaya ekspor tanpa filter tetap jalan saat booking
        // bertambah. Di atas puluhan ribu baris, ekspor sebaiknya beralih ke penulis XLSX bertahap.
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit !== -1 && $limit < ini_parse_quantity(self::EXPORT_MEMORY)) {
            ini_set('memory_limit', self::EXPORT_MEMORY);
        }
        $query = BookingFilter::fromRequest($request)
            ->apply(Booking::query()->where('hotel_id', $hotel->id))
            ->with('rooms.room.roomType')
            ->latest('id');

        return Excel::download(new BookingsExport($query), 'booking-'.$hotel->code.'-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Rincian satu booking beserta riwayat tagihan (E-27) dan riwayat statusnya (E-26).
     */
    public function show(Request $request, BookingNotifier $notifier, BookingHistory $history, string $code): View
    {
        $booking = Booking::query()
            ->where('code', $code)
            ->where('hotel_id', $this->hotel($request)->id)
            ->with(['hotel.domains', 'member', 'rooms', 'nights', 'discounts', 'payments', 'review'])
            ->firstOrFail();

        return view('admin.bookings.show', [
            'booking' => $booking,
            'payments' => $booking->payments->sortByDesc('id')->values(),
            'history' => $history->of($booking),
            'invoiceUrl' => $booking->status === BookingStatus::Paid ? $notifier->invoiceUrl($booking) : null,
            'backUrl' => $this->backToList(),
        ]);
    }

    /**
     * Membatalkan booking yang menunggu pembayaran atau lunas (E-28). Status yang dilihat staf ikut dikirim, supaya
     * booking yang statusnya berubah sejak halaman dibuka tidak ikut terbatalkan tanpa diperiksa lagi.
     */
    public function cancel(Request $request, CancelBooking $cancelBooking, string $code): RedirectResponse
    {
        $booking = Booking::query()
            ->where('code', $code)
            ->where('hotel_id', $this->hotel($request)->id)
            ->firstOrFail();

        $data = $request->validate([
            'status' => ['required', Rule::enum(BookingStatus::class)->only(BookingStatus::holdingInventory())],
            'reason' => ['required', 'string', 'max:'.CancelBooking::MAX_REASON],
            'notify_guest' => ['nullable', 'boolean'],
        ]);
        $notify = $request->boolean('notify_guest');

        /** @var Staff $staff */
        $staff = $request->user('staff');

        try {
            $cancelBooking->cancel($booking, BookingStatus::from($data['status']), $staff, $data['reason'], $notify);
        } catch (BookingChanged) {
            return redirect()->route('admin.bookings.show', ['code' => $booking->code])
                ->with('error', 'Status booking ini berubah sejak halamannya dibuka. Periksa lagi sebelum membatalkan.');
        }

        return redirect()->route('admin.bookings.show', ['code' => $booking->code])
            ->with('status', $notify ? 'Booking dibatalkan. Email pemberitahuan dikirim ke tamu.' : 'Booking dibatalkan tanpa email ke tamu.');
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
