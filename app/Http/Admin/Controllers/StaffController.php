<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use App\Domain\Staff\StaffEvent;
use App\Domain\Staff\StaffHistory;
use App\Http\Controllers\Controller;
use App\Notifications\StaffAccountCreated;
use App\Notifications\StaffResetPassword;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Akun staf panel admin (matriks fitur E-21): data diri, status aktif, super admin, posisi, dan hotel yang ditugaskan.
 * Khusus super admin (gate access.manage), karena siapa pun yang bisa mengatur hak akses bisa memberi dirinya semua hak.
 * Super admin tidak pernah menetapkan password staf: staf membuatnya sendiri lewat tautan di email (E-02). Staf tidak
 * dihapus, hanya dinonaktifkan, supaya namanya di jejak perubahan tetap ada.
 */
final class StaffController extends Controller
{
    public const int MAX_NAME = 50;

    public function __construct(private readonly StaffHistory $history) {}

    /**
     * Staf aktif lebih dulu, lalu menurut nama.
     */
    public function index(Request $request): View
    {
        return view('admin.staff.index', [
            'staff' => Staff::query()->with(['roles', 'hotels'])->orderByDesc('is_active')->orderBy('first_name')->orderBy('id')->get(),
            'me' => $this->actor($request),
        ]);
    }

    public function create(): View
    {
        return view('admin.staff.form', $this->formData(new Staff(['is_active' => true])));
    }

    /**
     * Membuat akun tanpa password, lalu mengirim email berisi tautan untuk membuat password bila akunnya aktif.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $staff = DB::transaction(function () use ($data): Staff {
            $staff = Staff::query()->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'is_active' => $data['is_active'],
            ]);
            $this->syncAccess($staff, $data);

            return $staff;
        });
        $this->history->record($staff, StaffEvent::Created, $this->actor($request));

        $back = redirect()->route('admin.staff.edit', ['staff' => $staff->id]);

        if (! $staff->is_active) {
            return $back->with('status', 'Staf ditambahkan dalam keadaan nonaktif, jadi tautan untuk membuat password belum dikirim. Setelah akunnya diaktifkan, kirim tautannya dari halaman ini.');
        }

        if ($this->sendLink($staff) !== Password::RESET_LINK_SENT) {
            return $back->with('warning', 'Staf ditambahkan, tetapi tautan untuk membuat password belum terkirim. Kirim ulang dari halaman ini.');
        }

        $this->history->record($staff, StaffEvent::PasswordLinkSent, $this->actor($request));

        return $back->with('status', 'Staf ditambahkan. Email berisi tautan untuk membuat password dikirim ke '.$staff->email.'.');
    }

    public function edit(Request $request, int $staff): View
    {
        $model = Staff::query()->with(['roles', 'hotels'])->findOrFail($staff);

        return view('admin.staff.form', [
            ...$this->formData($model),
            'isMe' => $model->is($this->actor($request)),
            'history' => $this->history->of($model),
        ]);
    }

    /**
     * Menyimpan data dan hak akses, lalu mencatat perubahannya. Staf yang dinonaktifkan keluar pada permintaan berikutnya.
     */
    public function update(Request $request, int $staff): RedirectResponse
    {
        $actor = $this->actor($request);
        $model = Staff::query()->findOrFail($staff);
        $data = $this->validated($request, $model);

        // Selalu ada super admin aktif: yang sedang mengubah tidak bisa menonaktifkan atau mencabut dirinya sendiri.
        if ($model->is($actor)) {
            $errors = array_filter([
                'is_active' => $data['is_active'] ? null : 'Anda tidak bisa menonaktifkan akun Anda sendiri.',
                'super_admin' => $data['super_admin'] ? null : 'Anda tidak bisa mencabut status super admin Anda sendiri.',
            ]);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $before = $this->snapshot($model);
        DB::transaction(function () use ($model, $data): void {
            $model->update([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'is_active' => $data['is_active'],
            ]);
            $this->syncAccess($model, $data);
        });

        $changes = self::changes($before, $this->snapshot($model));
        if ($changes !== []) {
            $this->history->record($model, StaffEvent::Updated, $actor, $changes);
        }

        return redirect()->route('admin.staff.edit', ['staff' => $model->id])->with('status', 'Data staf disimpan.');
    }

    /**
     * Mengirim tautan untuk mengatur password, misalnya untuk staf hasil impor yang belum punya password atau staf yang
     * tautan pertamanya sudah kedaluwarsa.
     */
    public function sendPasswordLink(Request $request, int $staff): RedirectResponse
    {
        $model = Staff::query()->findOrFail($staff);
        $back = redirect()->route('admin.staff.edit', ['staff' => $model->id]);

        // Reset password staf hanya berlaku untuk akun aktif.
        if (! $model->is_active) {
            return $back->with('error', 'Staf nonaktif tidak bisa mengatur password. Aktifkan dulu akunnya.');
        }

        $status = $this->sendLink($model);

        if ($status === Password::RESET_THROTTLED) {
            return $back->with('warning', 'Tautan untuk staf ini baru saja dikirim. Tunggu satu menit sebelum mengirim lagi.');
        }

        if ($status !== Password::RESET_LINK_SENT) {
            return $back->with('error', 'Tautan tidak bisa dikirim ke staf ini.');
        }

        $this->history->record($model, StaffEvent::PasswordLinkSent, $this->actor($request));

        return $back->with('status', 'Tautan untuk mengatur password dikirim ke '.$model->email.'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Staff $staff): array
    {
        return [
            'staff' => $staff,
            'positions' => Role::query()->where('guard_name', 'staff')->where('name', '!=', Staff::SUPER_ADMIN)->orderBy('name')->get(),
            'hotels' => Hotel::query()->orderBy('id')->get(),
            'isMe' => false,
            'history' => null,
        ];
    }

    /**
     * @return array{first_name: string, last_name: string|null, email: string, is_active: bool, super_admin: bool, position: Role|null, hotels: list<int>}
     */
    private function validated(Request $request, ?Staff $staff = null): array
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower($email)]);
        }
        $superAdmin = $request->boolean('super_admin');

        /** @var array{first_name: string, last_name?: string|null, email: string, position?: int|string|null, hotels?: array<array-key, int|string>|null} $data */
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:'.self::MAX_NAME],
            'last_name' => ['nullable', 'string', 'max:'.self::MAX_NAME],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('staff', 'email')->ignore($staff?->id)],
            // Staf biasa perlu posisi dan hotel; super admin bisa membuka semua hotel dengan semua hak.
            'position' => [$superAdmin ? 'nullable' : 'required', 'integer',
                Rule::exists('roles', 'id')->where('guard_name', 'staff')->whereNot('name', Staff::SUPER_ADMIN)],
            'hotels' => [$superAdmin ? 'nullable' : 'required', 'array'],
            'hotels.*' => ['integer', Rule::exists('hotels', 'id')],
        ], [
            'email.unique' => 'Email ini sudah dipakai staf lain.',
            'position.required' => 'Pilih posisi, atau jadikan staf ini super admin.',
            'hotels.required' => 'Pilih paling sedikit satu hotel, atau jadikan staf ini super admin.',
        ], [
            'first_name' => 'nama depan', 'last_name' => 'nama belakang', 'email' => 'email', 'position' => 'posisi',
            'hotels' => 'hotel', 'hotels.*' => 'hotel',
        ]);

        $position = $data['position'] ?? null;

        return [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? null,
            'email' => $data['email'],
            'is_active' => $request->boolean('is_active'),
            'super_admin' => $superAdmin,
            'position' => $position === null ? null : Role::query()->findOrFail((int) $position),
            'hotels' => array_values(array_map(intval(...), $data['hotels'] ?? [])),
        ];
    }

    /**
     * @param  array{super_admin: bool, position: Role|null, hotels: list<int>}  $data
     */
    private function syncAccess(Staff $staff, array $data): void
    {
        $roles = $data['super_admin'] ? [Staff::SUPER_ADMIN] : [];
        if ($data['position'] !== null) {
            $roles[] = $data['position']->name;
        }

        $staff->syncRoles($roles);
        $staff->hotels()->sync($data['hotels']);
    }

    /**
     * Staf yang belum punya password menerima email "akun sudah dibuat" dengan tombol "Buat password"; yang sudah punya
     * menerima email atur password biasa.
     */
    private function sendLink(Staff $staff): string
    {
        return Password::broker('staff')->sendResetLink(
            ['email' => $staff->email, 'is_active' => true],
            static function (Staff $user, string $token): void {
                $user->notify($user->hasPassword() ? new StaffResetPassword($token) : new StaffAccountCreated($token));
            },
        );
    }

    /**
     * @return array{name: string, email: string, active: bool, super: bool, position: string|null, hotels: list<string>}
     */
    private function snapshot(Staff $staff): array
    {
        $staff->refresh()->load(['roles', 'hotels']);
        $roles = $staff->roles->pluck('name');
        $position = $roles->first(fn (string $role): bool => $role !== Staff::SUPER_ADMIN);

        return [
            'name' => $staff->fullName(),
            'email' => $staff->email,
            'active' => $staff->is_active,
            'super' => $roles->contains(Staff::SUPER_ADMIN),
            'position' => is_string($position) ? $position : null,
            'hotels' => array_values($staff->hotels->sortBy('id')->map(fn (Hotel $hotel): string => $hotel->name)->all()),
        ];
    }

    /**
     * Perubahan yang bisa dibaca untuk jejak akun.
     *
     * @param  array{name: string, email: string, active: bool, super: bool, position: string|null, hotels: list<string>}  $before
     * @param  array{name: string, email: string, active: bool, super: bool, position: string|null, hotels: list<string>}  $after
     * @return list<string>
     */
    private static function changes(array $before, array $after): array
    {
        $changes = [];

        if ($before['name'] !== $after['name']) {
            $changes[] = 'Nama: '.$before['name'].' → '.$after['name'];
        }
        if ($before['email'] !== $after['email']) {
            $changes[] = 'Email: '.$before['email'].' → '.$after['email'];
        }
        if ($before['active'] !== $after['active']) {
            $changes[] = $after['active'] ? 'Diaktifkan' : 'Dinonaktifkan';
        }
        if ($before['super'] !== $after['super']) {
            $changes[] = $after['super'] ? 'Dijadikan super admin' : 'Status super admin dicabut';
        }
        if ($before['position'] !== $after['position']) {
            $changes[] = 'Posisi: '.($before['position'] ?? '—').' → '.($after['position'] ?? '—');
        }
        if ($before['hotels'] !== $after['hotels']) {
            $changes[] = 'Hotel: '.($after['hotels'] === [] ? '—' : implode(', ', $after['hotels']));
        }

        return $changes;
    }

    private function actor(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }
}
