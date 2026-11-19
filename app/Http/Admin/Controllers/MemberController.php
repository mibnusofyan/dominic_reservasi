<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Member\Country;
use App\Domain\Member\Member;
use App\Domain\Member\MemberEvent;
use App\Domain\Member\MemberHistory;
use App\Domain\Member\MemberPasswordLink;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Admin\Filters\MemberFilter;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

/**
 * Member di panel admin (matriks fitur E-19, E-20). Staf hotel hanya melihat tamu yang pernah booking di hotel aktifnya,
 * apa pun status booking-nya, dan member yang ditambahkan staf hotel itu; member lain dijawab 404. Hanya super admin
 * yang boleh melihat semua member. Staf menambahkan member dan mengirim tautan pengaturan password, tetapi tidak pernah
 * menetapkan atau mengetahui password member. Hak aksesnya permission members.manage (routes/admin.php).
 */
final class MemberController extends Controller
{
    private const int PER_PAGE = 25;

    private const int BOOKINGS_PER_PAGE = 10;

    public function __construct(
        private readonly ActiveHotel $activeHotel,
        private readonly MemberHistory $history,
        private readonly MemberPasswordLink $passwordLink,
    ) {}

    /**
     * Member terbaru lebih dulu, dengan jumlah booking masing-masing di hotel aktif.
     */
    public function index(Request $request): View
    {
        $hotel = $this->hotel($request);
        $canSeeAll = $this->staff($request)->isSuperAdmin();
        $filter = MemberFilter::fromRequest($request, $canSeeAll);

        return view('admin.members.index', [
            'filter' => $filter,
            'canSeeAll' => $canSeeAll,
            'members' => $filter->apply($filter->all ? Member::query() : Member::guestsOf($hotel))
                ->with('socialAccounts')
                ->withCount(['bookings as hotel_bookings_count' => fn (Builder $bookings) => $bookings->where('hotel_id', $hotel->id)])
                ->latest('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->hotel($request);

        return view('admin.members.create', [
            'countries' => Country::query()->orderBy('name')->get(['id', 'name']),
            'defaultCountryId' => Country::query()->where('iso2', 'ID')->value('id'),
        ]);
    }

    /**
     * Menambahkan member tanpa password, lalu mengirim email berisi tautan untuk membuat password pertamanya (E-20).
     * Persetujuan email promosi tidak bisa diberikan staf, jadi selalu tidak; member bisa mengubahnya di profilnya.
     */
    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $data = $this->validated($request);

        $member = Member::query()->create($data + [
            'accepts_marketing' => false,
            'joined_at' => today(),
            'created_by_hotel_id' => $hotel->id,
        ]);
        $this->history->record($member, MemberEvent::Created, $this->staff($request), $hotel);
        $this->passwordLink->welcome($member, $hotel);

        return redirect()->route('admin.members.show', ['member' => $member->id])
            ->with('status', 'Member ditambahkan. Email berisi tautan untuk membuat password dikirim ke '.$member->email.'.');
    }

    /**
     * Rincian akun member dan booking-nya di hotel aktif. Super admin juga melihat jumlah booking di hotel lain dan
     * jejak tindakan staf dari semua hotel; staf hotel hanya jejak dari hotelnya.
     */
    public function show(Request $request, int $member): View
    {
        $hotel = $this->hotel($request);
        $isSuperAdmin = $this->staff($request)->isSuperAdmin();
        $model = $this->member($request, $member)->load(['country', 'socialAccounts', 'createdByHotel']);
        $history = $this->history->of($model, $isSuperAdmin ? null : $hotel);

        return view('admin.members.show', [
            'member' => $model,
            // Satu member hasil impor punya ratusan booking di satu hotel, jadi daftarnya dibagi per halaman.
            'bookings' => $model->bookings()->where('hotel_id', $hotel->id)->with('rooms')->latest('id')
                ->paginate(self::BOOKINGS_PER_PAGE)->fragment('booking'),
            'otherBookings' => $isSuperAdmin ? $model->bookings()->where('hotel_id', '!=', $hotel->id)->count() : null,
            'history' => $history,
            'historyHotels' => Hotel::query()
                ->whereIn('id', $history->map(fn (Activity $entry): mixed => $entry->getProperty('hotel_id'))->filter()->unique()->values())
                ->pluck('name', 'id'),
        ]);
    }

    /**
     * Mengirim tautan untuk mengatur password baru ke email member, ke situs hotel aktif (E-20).
     */
    public function sendPasswordLink(Request $request, int $member): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $model = $this->member($request, $member);
        $back = redirect()->route('admin.members.show', ['member' => $model->id]);

        $status = $this->passwordLink->reset($model, $hotel);

        if ($status === Password::RESET_THROTTLED) {
            return $back->with('warning', 'Tautan untuk member ini baru saja dikirim. Tunggu satu menit sebelum mengirim lagi.');
        }

        if ($status !== Password::RESET_LINK_SENT) {
            return $back->with('error', 'Member ini tidak punya email, jadi tautan tidak bisa dikirim.');
        }

        $this->history->record($model, MemberEvent::PasswordLinkSent, $this->staff($request), $hotel);

        return $back->with('status', 'Tautan untuk mengatur password dikirim ke '.$model->email.'.');
    }

    /**
     * Isian formulir tambah member, dengan aturan yang sama seperti pendaftaran di situs (matriks fitur B-01), tanpa
     * password dan persetujuan.
     *
     * @return array{first_name: string, last_name: string|null, email: string, phone: string|null, country_id: int}
     */
    private function validated(Request $request): array
    {
        // Spasi di tepi isian sudah dibuang middleware bawaan, dan isian kosong menjadi null. Email disimpan dalam huruf
        // kecil (Member::email()), jadi isian yang dikembalikan ke formulir juga ditulis begitu.
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower($email)]);
        }

        /** @var array{first_name: string, last_name?: string|null, email: string, phone?: string|null, country_id: int|string} $data */
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:50'],
            'last_name' => ['nullable', 'string', 'max:100'],
            // Unik di seluruh tabel, termasuk akun yang sudah dihapus, sama dengan indeks unik kolomnya.
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('members', 'email')],
            'phone' => ['nullable', 'string', 'max:20', 'regex:'.Member::PHONE_PATTERN],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
        ], [
            'email.unique' => 'Email ini sudah terdaftar sebagai member.',
        ]);

        return [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? null,
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'country_id' => (int) $data['country_id'],
        ];
    }

    /**
     * Member yang boleh dibuka staf: tamu hotel aktif, atau semua member bagi super admin. Lainnya 404 (TL-07).
     */
    private function member(Request $request, int $id): Member
    {
        $query = $this->staff($request)->isSuperAdmin() ? Member::query() : Member::guestsOf($this->hotel($request));

        return $query->findOrFail($id);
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
