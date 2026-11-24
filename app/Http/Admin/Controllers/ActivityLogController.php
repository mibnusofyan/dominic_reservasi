<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Room;
use App\Domain\Hotel\Hotel;
use App\Domain\Member\Review;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Admin\Filters\ActivityFilter;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/**
 * Log aktivitas (matriks fitur E-26): semua jejak perubahan dari panel admin, booking tamu, dan pembayaran dalam satu
 * daftar, terbaru lebih dulu, dengan saringan bagian, hotel, staf, dan tanggal. Hanya untuk super admin (gate
 * activity-log.view; routes/admin.php). Cara membaca setiap catatan ada di App\Http\Admin\ActivityEntry.
 */
final class ActivityLogController extends Controller
{
    private const int PER_PAGE = 50;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function index(Request $request): View
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');
        $filter = ActivityFilter::fromRequest($request);

        $entries = $filter->apply(Activity::query())
            ->with([
                'causer',
                // Jejak harga dan jatah kamar yang sudah dihapus tetap menyebut nama kamarnya, dan ulasan ditautkan ke
                // rincian bookingnya.
                'subject' => fn (MorphTo $subject) => $subject
                    ->constrain([Room::class => fn (Builder $rooms) => $rooms->withoutGlobalScope(SoftDeletingScope::class)])
                    ->morphWith([Review::class => ['booking']]),
            ])
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.activity-log.index', [
            'filter' => $filter,
            'entries' => $entries,
            'hotels' => Hotel::query()->orderBy('id')->pluck('name', 'id')->all(),
            'staffOptions' => Staff::query()->orderByDesc('is_active')->orderBy('first_name')->orderBy('id')->get(),
            'activeHotelId' => $this->activeHotel->for($staff)?->id,
        ]);
    }
}
