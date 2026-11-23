<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Moderasi dan balasan ulasan hotel aktif (matriks fitur E-18 dan C-15; MATRIKS-FITUR.md Lampiran A.3). Ulasan masuk
 * dengan status menunggu moderasi dan baru tampil di beranda hotel (A-02) setelah staf menampilkannya. Ulasan hotel lain
 * dijawab 404 (TL-07). Hak aksesnya permission reviews.manage (routes/admin.php).
 */
final class ReviewController extends Controller
{
    /** Sama dengan batas komentar tamu (config booking.max_review_comment). */
    public const int MAX_REPLY = 2000;

    private const int PER_PAGE = 25;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    /**
     * Ulasan terbaru lebih dulu, bisa disaring menurut status, dengan jumlah ulasan per status.
     */
    public function index(Request $request): View
    {
        $hotel = $this->hotel($request);
        $filter = $request->query('status');
        $status = ReviewStatus::tryFrom(is_string($filter) ? $filter : '');

        return view('admin.reviews.index', [
            'status' => $status,
            'counts' => Review::query()->where('hotel_id', $hotel->id)
                ->selectRaw('status, COUNT(*) AS total')->groupBy('status')
                ->pluck('total', 'status')
                ->map(fn (mixed $total): int => (int) $total)
                ->all(),
            'reviews' => Review::query()->where('hotel_id', $hotel->id)
                ->when($status !== null, fn ($query) => $query->where('status', $status))
                ->with(['member', 'booking', 'replier'])
                ->latest('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString(),
        ]);
    }

    /**
     * Menampilkan ulasan di beranda hotel. Waktu pertama kali tampil tetap tersimpan bila ulasan disembunyikan lalu
     * ditampilkan lagi.
     */
    public function publish(Request $request, int $review): RedirectResponse
    {
        $model = $this->review($request, $review);
        $model->update(['status' => ReviewStatus::Published, 'published_at' => $model->published_at ?? now()]);

        return $this->back($model, 'Ulasan ditampilkan di beranda hotel.');
    }

    public function hide(Request $request, int $review): RedirectResponse
    {
        $model = $this->review($request, $review);
        $model->update(['status' => ReviewStatus::Hidden]);

        return $this->back($model, 'Ulasan disembunyikan dari situs.');
    }

    /**
     * Menyimpan balasan hotel, atau menghapusnya bila isiannya dikosongkan. Staf dan waktu balasan terakhir dicatat.
     */
    public function reply(Request $request, int $review): RedirectResponse
    {
        $model = $this->review($request, $review);

        // Setiap ulasan punya formulir balasannya sendiri, jadi galatnya disimpan per ulasan.
        /** @var array{reply?: string|null} $data */
        $data = $request->validateWithBag('review-'.$model->id, [
            'reply' => ['nullable', 'string', 'max:'.self::MAX_REPLY],
        ], [
            'reply.max' => 'Balasan paling banyak '.number_format(self::MAX_REPLY, 0, ',', '.').' karakter.',
        ]);

        $reply = $data['reply'] ?? null;

        if ($reply === null) {
            $model->update(['reply' => null, 'replied_by' => null, 'replied_at' => null]);

            return $this->back($model, 'Balasan dihapus.');
        }

        $model->update(['reply' => $reply, 'replied_by' => $this->staff($request)->id, 'replied_at' => now()]);

        return $this->back($model, 'Balasan disimpan.');
    }

    /**
     * Kembali ke daftar dengan saringan yang tadi dipakai, di kartu ulasan itu.
     */
    private function back(Review $review, string $message): RedirectResponse
    {
        return redirect()->back(302, [], route('admin.reviews.index'))
            ->withFragment('ulasan-'.$review->id)
            ->with('status', $message);
    }

    private function review(Request $request, int $id): Review
    {
        return Review::query()->where('hotel_id', $this->hotel($request)->id)->findOrFail($id);
    }

    private function staff(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }

    private function hotel(Request $request): Hotel
    {
        $hotel = $this->activeHotel->for($this->staff($request));

        abort_if($hotel === null, 403, 'Akun Anda belum ditugaskan ke hotel mana pun.');

        return $hotel;
    }
}
